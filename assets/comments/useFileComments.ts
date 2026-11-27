import { useCallback, useEffect, useMemo, useOptimistic, useRef, useState, useTransition } from 'react';
import { useFetcher } from 'react-router';
import type { ActionResult } from '../api/actionResult';
import type { RequestType } from '../api/types/common';
import type { Symbol as CodeSymbol } from '../api/types/symbol';
import { type LineRange, lineRange } from '../code/lineHash';
import { anchorInput } from '../code/rangeSelection';
import { sessionDraftKeys } from '../layout/useSessionDraft';
import type { CommentText } from './CommentBox';
import type { CommentIntent } from './commentIntent';
import { type DraftView, pendingDraft } from './draftView';
import type { ThreadView } from './threadView';

export type Composer = {
    /** A new key remounts the comment box with `initialBody`. */
    key: number;
    /** Null for a file comment. */
    range: LineRange | null;
    /** With `range`, the symbol that the comment anchors to. */
    symbol: CodeSymbol | null;
    initialTitle: string;
    initialBody: string;
    /** The "Ask for a plan first" checkbox. */
    requireApproval: boolean;
    type: RequestType;
    group: string;
    error: string | null;
    /** {@link composerDraftKey} */
    draftKey: string;
};

type Options = {
    reviewId: string;
    path: string;
    threads: ThreadView[];
    drafts: DraftView[];
    /** Sets the line selection. Gap G1: while a selection exists, the "+" stays on its last line. */
    select(range: LineRange | null): void;
    /** The symbol of a composer on lines without a chosen symbol. Null while the symbols load. */
    symbolAt(range: LineRange): CodeSymbol | null;
};

type Sent = { path: string; range: LineRange | null; symbol: CodeSymbol | null; text: CommentText };

/**
 * The one comment box of a file and D2 (D84). The pending comment shows at once; when the write fails, the box opens
 * again with the text, the error, and the line selection.
 */
export function useFileComments({ reviewId, path, threads, drafts, select, symbolAt }: Options) {
    const fetcher = useFetcher<ActionResult>();
    const [sending, startSending] = useTransition();
    const [shownDrafts, addDraft] = useOptimistic(drafts, (current: DraftView[], added: DraftView) => [...current, added]);
    const opened = useRef(0);
    const [composer, setComposer] = useState<(Composer & { path: string }) | null>(null);
    const [sent, setSent] = useState<Sent | null>(null);

    if (null !== sent && !sending) {
        setSent(null);
        const error = fetcher.data?.error;
        if (undefined !== error) {
            const { path: sentPath, range, symbol, text } = sent;
            opened.current += 1;
            const draftKey = composerDraftKey(reviewId, sentPath, range);
            setComposer({ key: opened.current, path: sentPath, range, symbol, initialTitle: text.title ?? '', initialBody: text.body, requireApproval: text.requireApproval, type: text.type, group: text.group ?? '', error, draftKey });
        }
    }

    // The symbols can arrive after the box opens, for example on a restored composer (D109).
    const shownComposer = useMemo(() => {
        if (composer?.path !== path) {
            return null;
        }
        const symbol = composer.symbol ?? (null === composer.range ? null : symbolAt(composer.range));

        return symbol === composer.symbol ? composer : { ...composer, symbol };
    }, [composer, path, symbolAt]);
    const failedRange = null === shownComposer || null === shownComposer.error ? null : shownComposer.range;

    useEffect(() => {
        if (null !== failedRange) {
            select(failedRange);
        }
    }, [failedRange, select]);

    const open = useCallback(
        (range: LineRange | null, symbol: CodeSymbol | null = null): void => {
            if (!sending) {
                opened.current += 1;
                const draftKey = composerDraftKey(reviewId, path, range);
                setComposer({ key: opened.current, path, range, symbol, initialTitle: '', initialBody: '', requireApproval: true, type: 'change', group: '', error: null, draftKey });
            }
        },
        [reviewId, path, sending],
    );

    const cancel = useCallback((): void => {
        setComposer(null);
        select(null);
    }, [select]);

    const submit = useCallback(
        (text: CommentText): boolean => {
            if (sending || null === shownComposer) {
                return false;
            }
            const { range, symbol, draftKey } = shownComposer;
            setComposer(null);
            select(null);
            setSent({ path, range, symbol, text });
            const intent: CommentIntent = { intent: 'draft', input: { kind: 'new_request', anchor: anchorInput(path, range, symbol?.fqn ?? null), ...text }, draftKey };
            startSending(async () => {
                addDraft(pendingDraft(range, text));
                await fetcher.submit(intent, { method: 'post', encType: 'application/json' });
            });

            return true;
        },
        [sending, shownComposer, path, select, addDraft, fetcher.submit],
    );

    return { threads, drafts: shownDrafts, composer: shownComposer, open, cancel, submit };
}

function composerKeyPrefix(reviewId: string, path: string): string {
    return `review:${reviewId}:file:${encodeURIComponent(path)}:`;
}

export function composerDraftKey(reviewId: string, path: string, range: LineRange | null): string {
    return `${composerKeyPrefix(reviewId, path)}${null === range ? 'file' : `lines:${range.start}-${range.end}`}`;
}

/** The anchor of a composer whose text a reload kept: its lines, null for the file, undefined without one. */
export function storedComposerRange(reviewId: string, path: string): LineRange | null | undefined {
    return storedComposers(reviewId, path)[0]?.range;
}

/** The composers of the file whose text the tab keeps: the file comment first, then by start line. */
export function storedComposers(reviewId: string, path: string): { draftKey: string; range: LineRange | null }[] {
    const prefix = composerKeyPrefix(reviewId, path);
    const composers: { draftKey: string; range: LineRange | null }[] = [];
    for (const draftKey of sessionDraftKeys(prefix)) {
        const anchor = draftKey.slice(prefix.length);
        const lines = /^lines:(\d+)-(\d+)$/.exec(anchor);
        if ('file' === anchor) {
            composers.push({ draftKey, range: null });
        } else if (null !== lines) {
            composers.push({ draftKey, range: lineRange(Number(lines[1]), Number(lines[2])) });
        }
    }

    return composers.sort((first, second) => (first.range?.start ?? 0) - (second.range?.start ?? 0) || (first.range?.end ?? 0) - (second.range?.end ?? 0));
}
