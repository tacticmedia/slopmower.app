import type { Node, QueryMatch } from 'web-tree-sitter';
import type { LanguageRow, LoadedLanguage } from './languages.ts';

/** symbol.schema.json, with the range flattened. */
export type ExtractedSymbol = {
    kind: string;
    fqn: string;
    name: string;
    parentFqn: string | null;
    startLine: number;
    endLine: number;
    declarationStartLine: number;
    docStartLine: number | null;
};

export type SymbolTable = { parseError: boolean; symbols: ExtractedSymbol[] };

export const PARSE_BUDGET_MILLISECONDS = 2000;

const CONTAINERS: ReadonlySet<string> = new Set(['class', 'interface', 'trait', 'enum', 'struct', 'module']);

const MEMBERS: ReadonlySet<string> = new Set(['method', 'property', 'class_constant', 'enum_case']);

const SUFFIXES: Readonly<Record<string, string>> = { function: '()', method: '()', macro: '!' };

/** Captures that are no kind: the name, the parent inside the enclosing container, and the trait of a Rust trait impl. */
const ROLES: ReadonlySet<string> = new Set(['name', 'parent', 'as']);

/** A capture that starts with `_` only feeds a predicate of the query, such as the keyword of an Elixir definition. */
export function isKind(capture: string): boolean {
    return !ROLES.has(capture) && !capture.startsWith('_');
}

/** `node` carries the kind capture, `outer` is its outermost wrapper. `parent` and `as` are capture texts. */
type Declaration = { kind: string; name: string; node: Node; outer: Node; pattern: number; parent: string | null; as: string | null };

/**
 * A tree with an error, or a parse over the budget, gives a parse error and no symbols. Symbols are in document order.
 */
export function extract({ row, parser, query }: LoadedLanguage, source: string, budgetMilliseconds = PARSE_BUDGET_MILLISECONDS): SymbolTable {
    const deadline = performance.now() + budgetMilliseconds;
    const tree = parser.parse(source, null, { progressCallback: () => performance.now() > deadline });

    if (null === tree) {
        // A cancelled parse would resume at the next call.
        parser.reset();

        return { parseError: true, symbols: [] };
    }

    try {
        return tree.rootNode.hasError ? { parseError: true, symbols: [] } : { parseError: false, symbols: symbols(row, query.matches(tree.rootNode)) };
    } finally {
        tree.delete();
    }
}

function symbols(row: LanguageRow, matches: QueryMatch[]): ExtractedSymbol[] {
    const containers = new Map<number, ExtractedSymbol>();
    const byOuterNode = new Map<number, ExtractedSymbol>();
    const found: ExtractedSymbol[] = [];

    for (const declaration of declarations(row, matches)) {
        const container = enclosingContainer(row, declaration.outer, containers);

        if (undefined === container) {
            continue;
        }

        const containerFqn = container?.fqn ?? null;
        const parentFqn = null === declaration.parent ? containerFqn : joined(row, containerFqn, declaration.parent);

        if (MEMBERS.has(declaration.kind) && null === parentFqn) {
            continue;
        }

        const symbol = toSymbol(row, declaration, parentFqn);
        const earlier = adjacentWithFqn(row, declaration.outer, symbol.fqn, byOuterNode);

        if (undefined === earlier) {
            found.push(symbol);
        } else {
            earlier.endLine = symbol.endLine;
        }

        const kept = earlier ?? symbol;
        byOuterNode.set(declaration.outer.id, kept);

        if (CONTAINERS.has(declaration.kind)) {
            containers.set(declaration.node.id, kept);
        }
    }

    return found;
}

/**
 * One declaration per name node, in document order.
 */
function declarations(row: LanguageRow, matches: QueryMatch[]): Declaration[] {
    const byNameNode = new Map<number, Declaration>();

    for (const { patternIndex, captures } of matches) {
        const name = captures.find((capture) => 'name' === capture.name)?.node;
        const kind = captures.find((capture) => isKind(capture.name));
        const known = undefined === name ? undefined : byNameNode.get(name.id);

        if (undefined !== name && undefined !== kind && (undefined === known || patternIndex < known.pattern)) {
            byNameNode.set(name.id, {
                kind: kind.name,
                name: name.text,
                node: kind.node,
                outer: outermost(row, kind.node),
                pattern: patternIndex,
                parent: captureText(captures, 'parent'),
                as: captureText(captures, 'as'),
            });
        }
    }

    return [...byNameNode.values()].sort((first, second) => first.outer.startIndex - second.outer.startIndex || first.node.startIndex - second.node.startIndex);
}

/** Whitespace runs become one space, so the FQN does not depend on the line breaks of a type. */
function captureText(captures: QueryMatch['captures'], name: string): string | null {
    return captures.find((capture) => name === capture.name)?.node.text.replace(/\s+/g, ' ') ?? null;
}

function outermost(row: LanguageRow, node: Node): Node {
    let outer = node;

    while (null !== outer.parent && row.wrappers.includes(outer.parent.type)) {
        outer = outer.parent;
    }

    return outer;
}

/**
 * @returns Null at the top level, undefined inside an opaque node
 */
function enclosingContainer(row: LanguageRow, outer: Node, containers: ReadonlyMap<number, ExtractedSymbol>): ExtractedSymbol | null | undefined {
    for (let child = outer, node = outer.parent; null !== node; child = node, node = node.parent) {
        if (row.opaque.includes(node.type) && !row.transparent.includes(child.type)) {
            return undefined;
        }

        const container = containers.get(node.id);

        if (undefined !== container) {
            return container;
        }
    }

    return null;
}

function joined(row: LanguageRow, parentFqn: string | null, name: string): string {
    return null === parentFqn ? name : `${parentFqn}${row.separator}${name}`;
}

/**
 * D7: the range starts at the doc comment, or at an attribute above it. The declaration starts at its first attribute.
 * A node that ends at column 0 ends on the line before. A member of a trait impl is `<parent as trait>::name`.
 */
function toSymbol(row: LanguageRow, { kind, name, outer, as }: Declaration, parentFqn: string | null): ExtractedSymbol {
    let first = outer;
    let doc: Node | null = null;
    let below = outer;

    for (let above = previousNamed(outer); null !== above; above = above.previousNamedSibling) {
        if (row.attributes.includes(above.type)) {
            first = above;
        } else if (isDocCommentLine(row, above, below, null !== doc)) {
            if (true === row.docComment?.test(above.text)) {
                doc = above;
            }
        } else {
            break;
        }

        below = above;
    }

    const declarationStartLine = first.startPosition.row + 1;
    const docStartLine = null === doc ? null : doc.startPosition.row + 1;
    const { row: endRow, column: endColumn } = outer.endPosition;

    return {
        kind,
        fqn: joined(row, null === as || null === parentFqn ? parentFqn : `<${parentFqn} as ${as}>`, `${name}${SUFFIXES[kind] ?? ''}`),
        name,
        parentFqn,
        startLine: Math.min(docStartLine ?? declarationStartLine, declarationStartLine),
        endLine: 0 === endColumn && endRow > outer.startPosition.row ? endRow : endRow + 1,
        declarationStartLine,
        docStartLine,
    };
}

/**
 * A comment of the doc comment run: it starts its line, and a blank line to the node below ends the run after the
 * first doc comment line, or in a row with `docCommentAdjacent`.
 */
function isDocCommentLine({ docComment, docCommentContinuation, docCommentAdjacent }: LanguageRow, comment: Node, below: Node, inDocComment: boolean): boolean {
    const matches = true === docComment?.test(comment.text) || true === docCommentContinuation?.test(comment.text);
    const blankLineBelow = comment.endPosition.row + 1 < below.startPosition.row;

    return matches && startsItsLine(comment) && !((inDocComment || docCommentAdjacent) && blankLineBelow);
}

/** A comment after code on its line, as in `x = 1 // note`, is no doc comment. */
function startsItsLine(comment: Node): boolean {
    const before = comment.previousNamedSibling;

    return null === before || before.endPosition.row < comment.startPosition.row || 0 === before.endPosition.column;
}

/**
 * A parent that starts with the node passes the search on to its own previous sibling: a Ruby body starts at its first
 * statement, after the comments before it.
 */
function previousNamed(node: Node): Node | null {
    let current = node;

    while (null === current.previousNamedSibling && null !== current.parent && current.parent.startIndex === current.startIndex) {
        current = current.parent;
    }

    return current.previousNamedSibling;
}

/**
 * The symbol of the declaration right before `outer`, past comments and the attributes of `outer`, if it has `fqn`. A
 * joined symbol keeps the kind and the start of its first declaration.
 */
function adjacentWithFqn(row: LanguageRow, outer: Node, fqn: string, byOuterNode: ReadonlyMap<number, ExtractedSymbol>): ExtractedSymbol | undefined {
    let before = outer.previousNamedSibling;

    while (null !== before && (before.isExtra || row.attributes.includes(before.type))) {
        before = before.previousNamedSibling;
    }

    const earlier = null === before ? undefined : byOuterNode.get(before.id);

    return earlier?.fqn === fqn ? earlier : undefined;
}
