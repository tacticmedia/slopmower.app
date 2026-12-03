import { describe, expect, it } from 'vitest';
import { API_TOKEN_SCOPES, API_TOKEN_STATES } from './types/api-token';
import { CARRY_OVER_OUTCOMES } from './types/carry-over-result';
import { COMMIT_DIFF_FILE_STATUSES } from './types/commit-diff';
import {
    ACTIONS,
    ACTOR_KINDS,
    ANCHOR_KINDS,
    APPROVAL_MODES,
    AWAITING_VALUES,
    CODE_ACCESSES,
    COMMENT_LABELS,
    COMMIT_LINK_STATES,
    ERROR_CODES,
    EVENT_TYPES,
    INDEX_STATES,
    ISSUE_APPROVALS,
    MATERIALS,
    ISSUE_CATEGORIES,
    ISSUE_ENTRY_KINDS,
    ISSUE_FIELDS,
    ISSUE_LINK_KINDS,
    ISSUE_PARTY_KINDS,
    ISSUE_PRIORITIES,
    ISSUE_SECTIONS,
    ISSUE_STATUSES,
    LOCATION_STATUSES,
    ORPHAN_REASONS,
    PROPOSAL_STATES,
    PULL_REQUEST_STATES,
    REPOSITORY_ACCESSES,
    REPOSITORY_SOURCES,
    REQUEST_STATUSES,
    REQUEST_TYPES,
    RESOLUTIONS,
    REVIEW_STATES,
    SUGGESTION_STATES,
    SYMBOL_KINDS,
    THREAD_ENTRY_TYPES,
    TOURS,
    USAGE_LIMITS,
    WAITING_FOR,
    WORKSPACES,
} from './types/common';
import { DRAFT_KINDS } from './types/draft';
import { REPOSITORY_UNAVAILABLE_REASONS } from './types/error';
import { FILE_CONTENT_TYPES } from './types/file-content';
import { ISSUE_COMMITS_UNAVAILABLE_REASONS } from './types/issue';
import { LOCATION_TARGETS } from './types/location';
import { SIGN_IN_METHODS } from './types/me';
import { SYNC_STATES } from './types/repository';
import { TREE_ENTRY_TYPES } from './types/tree-entry';

type Json = null | boolean | number | string | Json[] | { [key: string]: Json };

const schemas = new Map(
    Object.entries(
        import.meta.glob<Json>('../../docs/specs/schemas/*.schema.json', { eager: true, import: 'default' }),
    ).map(([path, schema]) => [path.slice(path.lastIndexOf('/') + 1), schema]),
);

const ENUM_ARRAYS: [schemaFileName: string, jsonPointer: string, tsArray: readonly (string | null)[]][] = [
    ['common.schema.json', '/$defs/RepositorySource/enum', REPOSITORY_SOURCES],
    ['common.schema.json', '/$defs/CodeAccess/enum', CODE_ACCESSES],
    ['common.schema.json', '/$defs/RepositoryAccess/enum', REPOSITORY_ACCESSES],
    ['common.schema.json', '/$defs/ReviewState/enum', REVIEW_STATES],
    ['common.schema.json', '/$defs/IndexState/enum', INDEX_STATES],
    ['common.schema.json', '/$defs/RequestStatus/enum', REQUEST_STATUSES],
    ['common.schema.json', '/$defs/Awaiting/enum', AWAITING_VALUES],
    ['common.schema.json', '/$defs/Resolution/enum', RESOLUTIONS],
    ['common.schema.json', '/$defs/AnchorKind/enum', ANCHOR_KINDS],
    ['common.schema.json', '/$defs/ActorKind/enum', ACTOR_KINDS],
    ['common.schema.json', '/$defs/CommitLinkState/enum', COMMIT_LINK_STATES],
    ['common.schema.json', '/$defs/LocationStatus/enum', LOCATION_STATUSES],
    ['common.schema.json', '/$defs/OrphanReason/enum', ORPHAN_REASONS],
    ['common.schema.json', '/$defs/ProposalState/enum', PROPOSAL_STATES],
    ['common.schema.json', '/$defs/PullRequestState/enum', PULL_REQUEST_STATES],
    ['common.schema.json', '/$defs/SuggestionState/enum', SUGGESTION_STATES],
    ['common.schema.json', '/$defs/SymbolKind/anyOf/0/enum', SYMBOL_KINDS],
    ['common.schema.json', '/$defs/Action/anyOf/0/enum', ACTIONS],
    ['common.schema.json', '/$defs/EventType/anyOf/0/enum', EVENT_TYPES],
    ['common.schema.json', '/$defs/ThreadEntryType/anyOf/0/enum', THREAD_ENTRY_TYPES],
    ['common.schema.json', '/$defs/ErrorCode/anyOf/0/enum', ERROR_CODES],
    ['common.schema.json', '/$defs/UsageLimit/anyOf/0/enum', USAGE_LIMITS],
    ['common.schema.json', '/$defs/Tour/anyOf/0/enum', TOURS],
    ['common.schema.json', '/$defs/Workspace/anyOf/0/enum', WORKSPACES],
    ['common.schema.json', '/$defs/RequestType/anyOf/0/enum', REQUEST_TYPES],
    ['common.schema.json', '/$defs/IssueStatus/enum', ISSUE_STATUSES],
    ['common.schema.json', '/$defs/IssueCategory/enum', ISSUE_CATEGORIES],
    ['common.schema.json', '/$defs/WaitingFor/enum', WAITING_FOR],
    ['common.schema.json', '/$defs/IssuePartyKind/enum', ISSUE_PARTY_KINDS],
    ['common.schema.json', '/$defs/IssuePriority/enum', ISSUE_PRIORITIES],
    ['common.schema.json', '/$defs/IssueApproval/enum', ISSUE_APPROVALS],
    ['common.schema.json', '/$defs/Material/enum', MATERIALS],
    ['common.schema.json', '/$defs/ApprovalMode/enum', APPROVAL_MODES],
    ['common.schema.json', '/$defs/IssueSection/enum', ISSUE_SECTIONS],
    ['common.schema.json', '/$defs/IssueEntryKind/anyOf/0/enum', ISSUE_ENTRY_KINDS],
    ['common.schema.json', '/$defs/IssueField/enum', ISSUE_FIELDS],
    ['common.schema.json', '/$defs/CommentLabel/enum', COMMENT_LABELS],
    ['common.schema.json', '/$defs/IssueLinkKind/enum', ISSUE_LINK_KINDS],
    ['error.schema.json', '/$defs/RepositoryUnavailableDetails/properties/reason/enum', REPOSITORY_UNAVAILABLE_REASONS],
    ['issue.schema.json', '/$defs/IssueCommits/properties/unavailable/items/properties/reason/enum', ISSUE_COMMITS_UNAVAILABLE_REASONS],
    ['location.schema.json', '/properties/target/enum', LOCATION_TARGETS],
    ['repository.schema.json', '/$defs/Sync/properties/state/enum', SYNC_STATES],
    ['commit-diff.schema.json', '/$defs/CommitDiffFile/properties/status/enum', COMMIT_DIFF_FILE_STATUSES],
    ['carry-over-result.schema.json', '/$defs/CarryOverOutcome/enum', CARRY_OVER_OUTCOMES],
    ['tree-entry.schema.json', '/properties/type/enum', TREE_ENTRY_TYPES],
    ['file-content.schema.json', '/properties/type/enum', FILE_CONTENT_TYPES],
    ['draft.schema.json', '/properties/kind/enum', DRAFT_KINDS],
    ['api-token.schema.json', '/properties/scope/enum', API_TOKEN_SCOPES],
    ['api-token.schema.json', '/properties/state/enum', API_TOKEN_STATES],
    ['me.schema.json', '/properties/user/properties/signInMethod/enum', SIGN_IN_METHODS],
    ['inputs.schema.json', '/$defs/CreateDraftInput/properties/kind/enum', DRAFT_KINDS],
    // The local branch of ConnectRepositoryInput, typed `'clone' | null`.
    ['inputs.schema.json', '/$defs/ConnectRepositoryInput/allOf/1/then/properties/codeAccess/enum', ['clone', null]],
    // The first status of CreateIssueInput, typed as these members of IssueStatus.
    ['inputs.schema.json', '/$defs/CreateIssueInput/properties/status/anyOf/0/enum', ['draft', 'backlog', 'todo']],
];

/** Keys of these keywords are names, not keywords. */
const NAME_MAP_KEYWORDS = new Set(['$defs', 'properties', 'patternProperties', 'dependentSchemas']);
/** Values of these keywords are data, not schemas. `if` holds conditions, not types. */
const SKIPPED_KEYWORDS = new Set(['enum', 'const', 'default', 'examples', 'if']);

function escapeToken(token: string): string {
    return token.replaceAll('~', '~0').replaceAll('/', '~1');
}

function isObject(value: Json | undefined): value is { [key: string]: Json } {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function collectEnumPointers(schema: Json, pointer: string, found: string[]): void {
    if (Array.isArray(schema)) {
        schema.forEach((item, index) => collectEnumPointers(item, `${pointer}/${index}`, found));

        return;
    }
    if (!isObject(schema)) {
        return;
    }
    for (const [keyword, value] of Object.entries(schema)) {
        const child = `${pointer}/${escapeToken(keyword)}`;
        if ('enum' === keyword) {
            found.push(child);
        }
        if (SKIPPED_KEYWORDS.has(keyword)) {
            continue;
        }
        if (NAME_MAP_KEYWORDS.has(keyword) && isObject(value)) {
            for (const [name, subschema] of Object.entries(value)) {
                collectEnumPointers(subschema, `${child}/${escapeToken(name)}`, found);
            }
            continue;
        }
        collectEnumPointers(value, child, found);
    }
}

function resolvePointer(document: Json, pointer: string): Json | undefined {
    let node: Json | undefined = document;
    for (const token of pointer.split('/').slice(1)) {
        const key = token.replaceAll('~1', '/').replaceAll('~0', '~');
        node = Array.isArray(node) ? node[Number(key)] : isObject(node) ? node[key] : undefined;
    }

    return node;
}

describe('ContractEnumsTest', () => {
    it('Each enum array equals its enum in docs/specs', () => {
        for (const [schemaFileName, jsonPointer, tsArray] of ENUM_ARRAYS) {
            const schema = schemas.get(schemaFileName);
            expect(schema, schemaFileName).toBeDefined();
            expect(resolvePointer(schema ?? null, jsonPointer), `${schemaFileName}#${jsonPointer}`).toEqual(tsArray);
        }

        const schemaPointers = [...schemas].flatMap(([schemaFileName, schema]) => {
            const found: string[] = [];
            collectEnumPointers(schema, '', found);

            return found.map((pointer) => `${schemaFileName}#${pointer}`);
        });
        const tablePointers = ENUM_ARRAYS.map(([schemaFileName, jsonPointer]) => `${schemaFileName}#${jsonPointer}`);
        expect(tablePointers.toSorted()).toEqual(schemaPointers.toSorted());
    });
});
