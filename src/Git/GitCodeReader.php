<?php

declare(strict_types=1);

namespace App\Git;

use App\Domain\Error\CommitNotFound;
use App\Domain\Error\InvalidInput;
use App\Domain\Git\BlobSha;
use App\Domain\Git\CommitInfo;
use App\Domain\Git\CommitSha;
use App\Domain\Git\CommitShaPrefix;
use App\Domain\Git\RefName;
use App\Domain\Git\RepoPath;

/**
 * Reads one git directory. Keeps one `cat-file --batch` process, and the renames of each commit range, until
 * {@see close()}. {@see \App\Application\CodeReaders::reset()} closes it between requests and messages.
 */
final class GitCodeReader implements CodeReader
{
    private const string HEADS = 'refs/heads/';

    /** 0000-01-01T00:00:00Z and 9999-12-31T23:59:59Z, the range of {@see \App\Domain\Event\Codec\TimeCodec}. */
    private const int FIRST_EVENT_TIME_UNIX_SECONDS = -62167219200;
    private const int LAST_EVENT_TIME_UNIX_SECONDS = 253402300799;

    private ?CatFileBatch $batch = null;

    /** @var array<string, array<string, string|null>> {@see changedPaths()} by commit range */
    private array $changedPaths = [];

    public function __construct(private readonly GitRunner $git, public readonly string $gitDir)
    {
    }

    /**
     * @throws CommitNotFound
     * @throws InvalidInput   For a short SHA that matches more than one commit or tag
     */
    public function resolveCommit(RefName $ref): CommitSha
    {
        return $this->resolve($ref->toString(), 'ref');
    }

    /**
     * @param string $field Of the InvalidInput
     *
     * @throws CommitNotFound
     * @throws InvalidInput   For a prefix that matches more than one commit or tag
     */
    public function resolvePrefix(CommitShaPrefix $prefix, string $field = 'commit'): CommitSha
    {
        $commit = $this->resolve($prefix->toString(), $field);

        // A ref with the same name as the prefix wins in rev-parse.
        if (!str_starts_with($commit->toString(), $prefix->toString())) {
            throw new CommitNotFound($prefix->toString());
        }

        return $commit;
    }

    /**
     * @return string|null The branch that HEAD names, for example `main`. Null for a detached HEAD.
     */
    public function headBranch(): ?string
    {
        try {
            $ref = trim($this->git->run($this->gitDir, ['symbolic-ref', '--quiet', 'HEAD']));
        } catch (GitFailed) {
            return null;
        }

        return str_starts_with($ref, self::HEADS) ? substr($ref, strlen(self::HEADS)) : null;
    }

    public function hasCommit(CommitSha $commit): bool
    {
        try {
            $this->git->run($this->gitDir, ['cat-file', '-e', '--end-of-options', "{$commit}^{commit}"]);

            return true;
        } catch (GitFailed) {
            return false;
        }
    }

    /**
     * The committer time within the years that events store, and the subject with invalid UTF-8 replaced, because event
     * payloads are JSON.
     *
     * @throws CommitNotFound
     */
    public function commitInfo(CommitSha $commit): CommitInfo
    {
        try {
            $output = $this->git->run($this->gitDir, ['log', '-1', '--format=%ct%x00%s', '--end-of-options', "{$commit}^{commit}"]);
        } catch (GitFailed) {
            throw new CommitNotFound($commit->toString());
        }

        [$committedAtUnixSeconds, $subject] = explode("\0", rtrim($output, "\n"), 2) + [1 => ''];
        $committedAt = max(self::FIRST_EVENT_TIME_UNIX_SECONDS, min(self::LAST_EVENT_TIME_UNIX_SECONDS, (int) $committedAtUnixSeconds));

        return new CommitInfo($commit, mb_scrub($subject, 'UTF-8'), new \DateTimeImmutable("@{$committedAt}"));
    }

    /**
     * The raw author identity, without the mailmap of the repository. The committer time.
     *
     * @throws CommitNotFound
     */
    public function commitDetails(CommitSha $commit): CommitDetails
    {
        try {
            // `format:` adds no line feed after the message.
            $output = $this->git->run($this->gitDir, ['log', '-1', '--no-mailmap', '--format=format:%P%x00%an%x00%ae%x00%ct%x00%s%x00%B', '--end-of-options', "{$commit}^{commit}"]);
        } catch (GitFailed) {
            throw new CommitNotFound($commit->toString());
        }

        [$parents, $authorName, $authorEmail, $committedAtUnixSeconds, $subject, $message] = explode("\0", $output, 6) + ['', '', '', '0', '', ''];
        $firstParent = explode(' ', $parents)[0];

        return new CommitDetails(
            $commit,
            '' === $firstParent ? null : CommitSha::fromString($firstParent),
            mb_scrub($subject, 'UTF-8'),
            mb_scrub($message, 'UTF-8'),
            mb_scrub($authorName, 'UTF-8'),
            mb_scrub($authorEmail, 'UTF-8'),
            new \DateTimeImmutable('@'.$committedAtUnixSeconds),
        );
    }

    /**
     * `git log` from the commit in its default order, without the mailmap, as {@see blame()}. Invalid UTF-8 is replaced.
     *
     * @return list<LogCommit> Newest first
     *
     * @throws GitFailed
     */
    public function log(CommitSha $from, int $limit): array
    {
        $output = $this->git->run($this->gitDir, ['log', '--no-mailmap', '-z', '-n', (string) $limit, '--format=format:%H%x00%an%x00%at%x00%ct%x00%s', '--end-of-options', $from->toString()]);

        if ('' === $output) {
            return [];
        }

        // With -z, NUL also separates the commits, so each record is 5 fields. A subject can be empty.
        return array_map(static fn (array $fields): LogCommit => self::logCommit($fields), array_chunk(explode("\0", $output), 5));
    }

    /**
     * @return list<string> Without `refs/heads/`
     *
     * @throws GitFailed
     */
    public function branches(): array
    {
        $output = $this->git->run($this->gitDir, ['for-each-ref', '--format=%(refname:lstrip=2)', self::HEADS]);

        return array_values(array_filter(explode("\n", $output), static fn (string $branch): bool => '' !== $branch));
    }

    /**
     * `git log` of branches, as {@see log()}.
     *
     * @param non-empty-list<string> $branches       Without `refs/heads/`
     * @param string|null            $exceptBranch   Leaves out the commits of this branch
     * @param string|null            $messagePattern An extended regular expression that one line of the message matches
     *
     * @return list<array{LogCommit, string}> Newest first, each commit with the branch of $branches through which git reached it
     *
     * @throws GitFailed
     */
    public function branchLog(array $branches, ?string $exceptBranch, ?string $messagePattern, int $limit): array
    {
        $revisions = array_map(static fn (string $branch): string => self::HEADS.$branch, $branches);
        if (null !== $exceptBranch) {
            $revisions[] = '^'.self::HEADS.$exceptBranch;
        }

        return $this->sourcedLog($revisions, [], $messagePattern, $limit);
    }

    /**
     * {@see branchLog()} of one branch. With $exceptBranch, `--cherry-pick --right-only` also leaves out each commit
     * whose patch $exceptBranch has after the fork point, for example the old copy of a rebased commit. One branch per
     * call, because with several branches git compares only the commits after the newest fork point.
     *
     * @return list<array{LogCommit, string}>
     *
     * @throws GitFailed
     */
    public function branchOnlyLog(string $branch, ?string $exceptBranch, ?string $messagePattern, int $limit): array
    {
        return null === $exceptBranch
            ? $this->sourcedLog([self::HEADS.$branch], [], $messagePattern, $limit)
            : $this->sourcedLog([self::HEADS.$exceptBranch.'...'.self::HEADS.$branch], ['--cherry-pick', '--right-only'], $messagePattern, $limit);
    }

    /**
     * The revisions go through standard input, so many branches stay within the argument limit. A branch that a fetch
     * removed meanwhile counts as no revision.
     *
     * @param list<string> $revisions
     * @param list<string> $options
     *
     * @return list<array{LogCommit, string}>
     */
    private function sourcedLog(array $revisions, array $options, ?string $messagePattern, int $limit): array
    {
        $grep = null === $messagePattern ? [] : ['--extended-regexp', "--grep={$messagePattern}"];
        $output = $this->git->run(
            $this->gitDir,
            ['log', '--no-mailmap', '-z', '-n', (string) $limit, '--format=format:%H%x00%an%x00%at%x00%ct%x00%s%x00%S', ...$options, ...$grep, '--ignore-missing', '--stdin'],
            standardInput: implode("\n", $revisions)."\n",
        );

        if ('' === $output) {
            return [];
        }

        // %S is the branch as given, also on the right of `...`, so it starts with refs/heads/.
        return array_map(
            static fn (array $fields): array => [self::logCommit($fields), mb_scrub(substr($fields[5] ?? '', strlen(self::HEADS)), 'UTF-8')],
            array_chunk(explode("\0", $output), 6),
        );
    }

    /**
     * `diff-tree -r -M --raw --numstat` of the commit against its first parent, or against the empty tree.
     *
     * @return list<ChangedFile> In git's order, or as `$select` returns them
     *
     * @throws GitFailed
     */
    public function changedFiles(?CommitSha $parent, CommitSha $commit, ?\Closure $select = null): array
    {
        $revisions = null === $parent ? ['--root', '--end-of-options', $commit->toString()] : ['--end-of-options', $parent->toString(), $commit->toString()];
        $records = explode("\0", rtrim($this->git->run($this->gitDir, ['diff-tree', '-r', '-M', '-z', '--raw', '--numstat', '--no-commit-id', ...$revisions]), "\0"));
        $index = 0;
        $raw = [];

        // Paths are read by position, so a path that starts with ":" is no raw record.
        while (1 === preg_match('/^:(\d{6}) (\d{6}) ([0-9a-f]{40,64}) ([0-9a-f]{40,64}) ([A-Z])\d*$/D', $records[$index] ?? '', $match)) {
            $status = ChangeStatus::fromRawLetter($match[5]);
            $raw[] = [$status, $match, $records[$index + 1] ?? '', $status->hasTwoPaths() ? $records[$index + 2] ?? '' : null];
            $index += $status->hasTwoPaths() ? 3 : 2;
        }

        // The numstat records follow in the same order. A rename has an empty path field, then both paths.
        $changes = array_map(static function (array $entry) use ($records, &$index): ChangedFile {
            [$status, $match, $firstPath, $secondPath] = $entry;
            [$additions, $deletions, $numstatPath] = explode("\t", $records[$index] ?? '', 3) + ['', '', ''];
            $index += '' === $numstatPath ? 3 : 1;
            $isAdded = ChangeStatus::Added === $status;
            $isDeleted = ChangeStatus::Deleted === $status;

            return new ChangedFile(
                $status,
                $secondPath ?? $firstPath,
                null === $secondPath ? null : $firstPath,
                $isAdded ? null : $match[1],
                $isDeleted ? null : $match[2],
                $isAdded ? null : $match[3],
                $isDeleted ? null : $match[4],
                '-' === $additions ? null : (int) $additions,
                '-' === $deletions ? null : (int) $deletions,
            );
        }, $raw);

        return null === $select ? $changes : $select($changes);
    }

    /**
     * `cat-file --batch-check`.
     *
     * @param list<string> $objectIds
     *
     * @return array<string, int> The size in bytes by object ID, without missing objects
     *
     * @throws GitFailed
     */
    public function objectSizes(array $objectIds): array
    {
        if ([] === $objectIds) {
            return [];
        }

        $output = $this->git->run($this->gitDir, ['cat-file', '--batch-check=%(objectname) %(objectsize)'], standardInput: implode("\n", $objectIds)."\n");
        $sizes = [];

        foreach (explode("\n", $output) as $line) {
            if (1 === preg_match('/^([0-9a-f]{40,64}) (\d+)$/D', $line, $match)) {
                $sizes[$match[1]] = (int) $match[2];
            }
        }

        return $sizes;
    }

    /**
     * @return list<TreeEntry>
     *
     * @throws GitFailed When the directory is missing or not a directory
     */
    public function lsTree(CommitSha $commit, ?RepoPath $directory = null): array
    {
        return $this->listTree($commit, $directory, []);
    }

    /**
     * @return list<TreeEntry> Blobs and submodules, without trees
     *
     * @throws GitFailed When the directory is missing or not a directory
     */
    public function lsTreeRecursive(CommitSha $commit, ?RepoPath $directory = null): array
    {
        return $this->listTree($commit, $directory, ['-r']);
    }

    /**
     * @return TreeEntry|null Null when nothing has this path at the commit
     *
     * @throws GitFailed
     */
    public function entryAt(CommitSha $commit, RepoPath $path): ?TreeEntry
    {
        $slash = strrpos($path->toString(), '/');
        $parent = false === $slash ? null : RepoPath::fromString(substr($path->toString(), 0, $slash));

        try {
            $siblings = $this->lsTree($commit, $parent);
        } catch (GitFailed $failure) {
            // GitRunner sets LC_ALL=C, so the messages of a missing parent and of a file or submodule parent are stable.
            $isMissingParent = null !== $parent && (str_ends_with($failure->getMessage(), ": fatal: Not a valid object name {$commit}:{$parent}")
                || str_ends_with($failure->getMessage(), ': fatal: not a tree object'));

            return $isMissingParent ? null : throw $failure;
        }

        return array_find($siblings, static fn (TreeEntry $entry): bool => $entry->path === $path->toString());
    }

    /**
     * Starts a process of its own, so the stream does not hold the shared batch process of the clone.
     *
     * @return StreamedBlob|null Null when the object is missing or not a blob
     *
     * @throws GitFailed
     */
    public function openBlob(BlobSha $blob): ?StreamedBlob
    {
        return StreamedBlob::open($this->git, $this->gitDir, $blob);
    }

    /**
     * @throws GitFailed
     */
    public function readBlob(BlobSha $blob): ?Blob
    {
        $batch = $this->batch ??= CatFileBatch::start($this->git, $this->gitDir);

        try {
            return $batch->blob($blob);
        } catch (GitFailed $failure) {
            $this->close();

            throw $failure;
        }
    }

    /**
     * `diff --name-status -M`, architecture section 5.4 `mapPath`.
     *
     * @return string|null The raw path of $path at $to: the new path of a rename, else $path. Null when it is deleted.
     *
     * @throws GitFailed
     */
    public function pathAfter(CommitSha $from, CommitSha $to, RepoPath $path): ?string
    {
        $changedPaths = $this->changedPaths["{$from}\0{$to}"] ??= $this->changedPaths($from, $to);

        return array_key_exists($path->toString(), $changedPaths) ? $changedPaths[$path->toString()] : $path->toString();
    }

    /**
     * @return array<string, string|null> The path at $to by the changed path at $from, null when it is deleted
     *
     * @throws GitFailed
     */
    private function changedPaths(CommitSha $from, CommitSha $to): array
    {
        $records = explode("\0", rtrim($this->git->run($this->gitDir, ['diff', '--name-status', '-M', '-z', '--no-color', '--end-of-options', $from->toString(), $to->toString(), '--']), "\0"));
        $changedPaths = [];
        $index = 0;

        // A record is the status and one path, or for a rename the status, the old path, and the new path.
        while (isset($records[$index + 1])) {
            $status = $records[$index][0] ?? '';
            $path = $records[$index + 1];

            if (!array_key_exists($path, $changedPaths)) {
                $changedPaths[$path] = match ($status) {
                    'D' => null,
                    'R' => $records[$index + 2] ?? throw new GitFailed('git diff --name-status returned a rename without a new path.'),
                    default => $path,
                };
            }

            $index += 'R' === $status ? 3 : 2;
        }

        return $changedPaths;
    }

    /**
     * The `--unified=0` diff of two blobs, one file section that {@see \App\Domain\Matching\UnifiedZeroDiffParser}
     * reads. Pathspecs would also match the files of a directory that took the name of the file.
     *
     * @throws GitFailed
     */
    public function unifiedZeroDiff(BlobSha $from, BlobSha $to): string
    {
        return $this->git->run($this->gitDir, ['diff', '--unified=0', '--no-color', '--no-ext-diff', '--no-textconv', '--text', '--end-of-options', $from->toString(), $to->toString()]);
    }

    /**
     * `git grep -F` without binary files.
     *
     * @return list<string> The raw paths of the files at the commit that contain the text, in path order
     *
     * @throws GitFailed
     */
    public function filesContaining(CommitSha $commit, string $fixedText): array
    {
        try {
            // The text reaches git through standard input, so no failure message or log line holds code.
            $output = $this->git->run($this->gitDir, ['grep', '--files-with-matches', '-z', '-I', '-F', '--no-color', '-f', '/dev/stdin', '--end-of-options', $commit->toString()], standardInput: "{$fixedText}\n");
        } catch (GitFailed $failure) {
            // git grep exits with 1 when no file matches.
            return 1 === $failure->exitCode ? [] : throw $failure;
        }

        $prefix = "{$commit}:";

        return array_values(array_map(
            static fn (string $name): string => str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : throw new GitFailed('git grep returned a name without the commit.'),
            array_filter(explode("\0", $output), static fn (string $name): bool => '' !== $name),
        ));
    }

    /**
     * `git blame --incremental`, without a mailmap: a bare clone reads `HEAD:.mailmap`, which a fetch moves. git blame
     * takes `--` after `--end-of-options` as a revision, so the path follows the revision without it.
     *
     * @param list<string> $ignoredCommits Full SHAs. git skips those that the clone lacks.
     *
     * @return array{ranges: list<BlameRange>, commits: list<BlameCommit>} Adjacent lines of one commit form one range.
     *                                                                     The commits are in the order of their first range.
     *
     * @throws GitFailed
     */
    public function blame(CommitSha $commit, RepoPath $path, array $ignoredCommits): array
    {
        $ignore = [] === $ignoredCommits ? [] : ['--ignore-revs-file', '/dev/stdin'];
        $output = $this->git->run(
            $this->gitDir,
            ['-c', 'mailmap.blob=', '-c', 'mailmap.file=', 'blame', '--incremental', ...$ignore, '--end-of-options', $commit->toString(), $path->toString()],
            standardInput: [] === $ignoredCommits ? null : implode("\n", $ignoredCommits)."\n",
        );
        /** @var list<array{int, int, string}> $groups Start line, line count, commit */
        $groups = [];
        /** @var array<string, array{author: string, mail: string, time: string, summary: string}> $headers */
        $headers = [];
        $current = null;

        foreach (explode("\n", $output) as $line) {
            if (1 === preg_match('/^([0-9a-f]{40}|[0-9a-f]{64}) \d+ (\d+) (\d+)$/D', $line, $match)) {
                $current = $match[1];
                $groups[] = [(int) $match[2], (int) $match[3], $current];
                $headers[$current] ??= ['author' => '', 'mail' => '', 'time' => '0', 'summary' => ''];
            } elseif (null !== $current) {
                // A commit has its headers only in its first group.
                [$key, $value] = explode(' ', $line, 2) + [1 => ''];
                match ($key) {
                    'author' => $headers[$current]['author'] = $value,
                    'author-mail' => $headers[$current]['mail'] = trim($value, '<>'),
                    'author-time' => $headers[$current]['time'] = $value,
                    'summary' => $headers[$current]['summary'] = $value,
                    default => null,
                };
            }
        }
        usort($groups, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        /** @var list<array{int, int, string}> $merged */
        $merged = [];
        foreach ($groups as [$startLine, $lineCount, $sha]) {
            $last = array_key_last($merged);
            if (null !== $last && $merged[$last][2] === $sha && $merged[$last][1] + 1 === $startLine) {
                $merged[$last][1] += $lineCount;
            } else {
                $merged[] = [$startLine, $startLine + $lineCount - 1, $sha];
            }
        }

        $commits = [];
        foreach ($merged as [, , $sha]) {
            $commits[$sha] ??= new BlameCommit(
                CommitSha::fromString($sha),
                mb_scrub($headers[$sha]['author'], 'UTF-8'),
                mb_scrub($headers[$sha]['mail'], 'UTF-8'),
                new \DateTimeImmutable('@'.$headers[$sha]['time']),
                mb_scrub($headers[$sha]['summary'], 'UTF-8'),
            );
        }

        return [
            'ranges' => array_map(static fn (array $range): BlameRange => new BlameRange($range[0], $range[1], CommitSha::fromString($range[2])), $merged),
            'commits' => array_values($commits),
        ];
    }

    public function withLocalCopy(CommitSha $commit, callable $callback): mixed
    {
        return $callback($this);
    }

    public function close(): void
    {
        $this->batch?->stop();
        $this->batch = null;
        $this->changedPaths = [];
    }

    /**
     * @param list<string> $fields SHA, author name, author time, committer time, and subject of `git log -z`
     */
    private static function logCommit(array $fields): LogCommit
    {
        [$sha, $authorName, $authoredAtUnixSeconds, $committedAtUnixSeconds, $subject] = $fields + ['', '', '0', '0', ''];

        return new LogCommit(
            CommitSha::fromString($sha),
            mb_scrub($subject, 'UTF-8'),
            mb_scrub($authorName, 'UTF-8'),
            new \DateTimeImmutable('@'.$authoredAtUnixSeconds),
            new \DateTimeImmutable('@'.$committedAtUnixSeconds),
        );
    }

    /**
     * The `^{commit}` peel makes git count only commits, and tags that point to commits, as candidates of a short SHA.
     */
    private function resolve(string $revision, string $field): CommitSha
    {
        try {
            return CommitSha::fromString(trim($this->git->run($this->gitDir, ['rev-parse', '--verify', '--end-of-options', "{$revision}^{commit}"])));
        } catch (GitFailed $failure) {
            // GitRunner sets LC_ALL=C, so the message is stable.
            throw str_contains($failure->getMessage(), "short object ID {$revision} is ambiguous") ? InvalidInput::field($field, "{$revision} matches more than one commit.") : new CommitNotFound($revision);
        }
    }

    /**
     * @param list<string> $options
     *
     * @return list<TreeEntry>
     */
    private function listTree(CommitSha $commit, ?RepoPath $directory, array $options): array
    {
        $treeish = null === $directory ? $commit->toString() : "{$commit}:{$directory}";
        $pathPrefix = null === $directory ? '' : "{$directory}/";

        return $this->treeEntries($this->git->run($this->gitDir, ['ls-tree', ...$options, '--long', '-z', '--end-of-options', $treeish]), $pathPrefix);
    }

    /**
     * @return list<TreeEntry>
     */
    private function treeEntries(string $output, string $pathPrefix): array
    {
        $entries = [];

        foreach (explode("\0", rtrim($output, "\0")) as $record) {
            if (1 === preg_match('/^(\d{6}) ([a-z]+) ([0-9a-f]{40,64}) +(-|\d+)\t(.+)$/sD', $record, $match)) {
                $entries[] = new TreeEntry($pathPrefix.$match[5], $match[1], ObjectType::from($match[2]), $match[3], '-' === $match[4] ? null : (int) $match[4]);
            }
        }

        return $entries;
    }
}
