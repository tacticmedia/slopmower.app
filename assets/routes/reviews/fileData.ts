import type { ActionFunctionArgs, LoaderFunctionArgs, ShouldRevalidateFunctionArgs } from 'react-router';
import { type ActionResult, writeResult } from '../../api/actionResult';
import { apiGet, apiGetAllPages, apiGetText, apiWrite } from '../../api/client';
import type { Blame } from '../../api/types/blame';
import type { FileContent } from '../../api/types/file-content';
import type { RequestThreadPage } from '../../api/types/lists';
import { gitHubBlob, isBinary, lineCount, reviewRepositoryId } from '../../code/githubCode';
import { writeComment } from '../../comments/commentAction';
import type { CommentIntent } from '../../comments/commentIntent';
import { type ThreadView, threadView } from '../../comments/threadView';
import type { ViewedIntent } from '../../review/ViewedCheckbox';
import { encodedRouteParam } from '../encodedRouteParam';
import { REQUEST_PAGE_LIMIT } from '../requests/requestData';
import { listDirectory } from './treeData';

export type FileView = {
    content: FileContent;
    /** Null when the file is not renderable. */
    text: string | null;
    threads: ThreadView[];
    /** Set on the blame route. */
    blame: Blame | null;
    /** The directories beside a Markdown file, which the links of its Preview open. Null for other files and on the blame route. */
    directories: ReadonlySet<string> | null;
};

export function fileLoader(args: LoaderFunctionArgs): Promise<FileView> {
    return fileView(args, true);
}

/** Preview and Code of a Markdown file differ only in `plain`, and show the same data. */
export function shouldRevalidateFile({ currentUrl, nextUrl, defaultShouldRevalidate }: ShouldRevalidateFunctionArgs): boolean {
    const viewChangeOnly = currentUrl.pathname === nextUrl.pathname && currentUrl.search !== nextUrl.search && withoutPlain(currentUrl) === withoutPlain(nextUrl);

    return !viewChangeOnly && defaultShouldRevalidate;
}

function withoutPlain(url: URL): string {
    const search = new URLSearchParams(url.search);
    search.delete('plain');

    return search.toString();
}

async function fileView({ request, params }: LoaderFunctionArgs, withPreview: boolean): Promise<FileView> {
    const reviewId = encodedRouteParam(params, 'reviewId');
    const metadata = await apiGet<FileContent>(`/api/v1/reviews/${reviewId}/file?path=${encodeURIComponent(params['*'] ?? '')}`, request.signal);
    const [{ content, text }, threads, directories] = await Promise.all([
        fileText(metadata, request.signal),
        fileThreads(reviewId, metadata.path, request.signal),
        withPreview && 'markdown' === metadata.language ? siblingDirectories(reviewId, metadata.path, request.signal) : null,
    ]);

    return { content, text, threads, blame: null, directories };
}

/** V6 of the directory of `path`. */
async function siblingDirectories(reviewId: string, path: string, signal: AbortSignal): Promise<ReadonlySet<string>> {
    const { items } = await listDirectory(reviewId, path.slice(0, Math.max(path.lastIndexOf('/'), 0)), signal);

    return new Set(items.filter(({ type }) => 'directory' === type).map((entry) => entry.path));
}

/**
 * V8, or in Browser only (D114) the blob from GitHub, because V7 then leaves out what needs the blob, and the rules of
 * V7 apply here. A file above the render limit is not read.
 */
async function fileText(content: FileContent, signal: AbortSignal): Promise<Pick<FileView, 'content' | 'text'>> {
    if (null !== content.rawUrl) {
        return { content, text: content.renderable ? await apiGetText(content.rawUrl, signal) : null };
    }

    if ('file' === content.type && content.tooLarge) {
        return { content: { ...content, renderable: false }, text: null };
    }
    const bytes = await gitHubBlob(await reviewRepositoryId(content.reviewId), content.blobSha, signal);
    const binary = isBinary(bytes);
    const renderable = 'file' === content.type && !binary;
    const text = new TextDecoder().decode(bytes);

    return {
        content: { ...content, binary, renderable, lineCount: renderable ? lineCount(text) : null, symlinkTarget: 'symlink' === content.type ? text : null },
        text: renderable ? text : null,
    };
}

/** The file route data plus V17. The blame view has no Preview. */
export async function blameLoader(args: LoaderFunctionArgs): Promise<FileView> {
    const blame = apiGet<Blame>(`/api/v1/reviews/${encodedRouteParam(args.params, 'reviewId')}/blame?path=${encodeURIComponent(args.params['*'] ?? '')}`, args.request.signal);
    const [view, loaded] = await Promise.all([fileView(args, false), blame]);

    return { ...view, blame: loaded };
}

export async function fileAction({ request, params }: ActionFunctionArgs): Promise<ActionResult> {
    const submitted = (await request.json()) as CommentIntent | ViewedIntent;
    const reviewId = encodedRouteParam(params, 'reviewId');
    const { signal } = request;

    if ('viewed' === submitted.intent) {
        return writeResult(() => apiWrite('PUT', `/api/v1/reviews/${reviewId}/viewed-files`, submitted.input, signal));
    }

    return writeResult(() => writeComment(reviewId, submitted, signal), submitted.draftKey);
}

/** Q1 matches a path prefix, so the requests of other files under it are left out. */
async function fileThreads(reviewId: string, path: string, signal: AbortSignal): Promise<ThreadView[]> {
    const query = new URLSearchParams({ path, sort: 'path', limit: String(REQUEST_PAGE_LIMIT), thread: 'true' });
    const page = await apiGetAllPages<RequestThreadPage>(`/api/v1/reviews/${reviewId}/requests?${query.toString()}`, signal);

    return page.items.filter((request) => request.anchor?.path === path).map(threadView);
}
