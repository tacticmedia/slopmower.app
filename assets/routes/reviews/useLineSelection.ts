import { useCallback, useState } from 'react';
import { useLocation, useNavigate } from 'react-router';
import { formatLineHash, type LineRange, parseLineHash } from '../../code/lineHash';

/**
 * The selection follows the line hash, and a finished selection writes it back.
 */
export function useLineSelection(path: string, lineCount: number | null) {
    const { search, hash } = useLocation();
    const navigate = useNavigate();
    const [link, setLink] = useState({ path, hash });
    const [selection, setSelection] = useState(() => linkedRange(hash, lineCount));

    if (link.path !== path || link.hash !== hash) {
        setLink({ path, hash });
        setSelection(linkedRange(hash, lineCount));
    }

    const writeHash = useCallback(
        // Clearing the hash is not a hash-only change for the router, which would run every loader again. A target
        // without `search` drops `?plain=1` of a Markdown file.
        (range: LineRange | null, flushSync: boolean) => void navigate({ search, hash: null === range ? '' : formatLineHash(range) }, { replace: true, defaultShouldRevalidate: false, flushSync }),
        [navigate, search],
    );

    // The hash renders before the next press: a later render of it would replace the range of a new drag.
    const commit = useCallback((range: LineRange | null) => writeHash(range, true), [writeHash]);

    // Without `flushSync`: `select` also runs in an effect, where React cannot flush and logs an error.
    const select = useCallback(
        (range: LineRange | null) => {
            setSelection(range);
            writeHash(range, false);
        },
        [writeHash],
    );

    return { selection, change: setSelection, commit, select };
}

function linkedRange(hash: string, lineCount: number | null): LineRange | null {
    const range = parseLineHash(hash);

    return null !== range && null !== lineCount && range.end <= lineCount ? range : null;
}
