import type { Ulid } from '../api/types/common';
import type {
    AcceptSuggestionInput,
    ApproveProposalInput,
    DismissSuggestionInput,
    GroupInput,
    OptionalNoteInput,
    PlanRequirementInput,
    RequiredNoteInput,
    TitleInput,
    TypeInput,
    WontDoInput,
} from '../api/types/inputs';
import type { CommentIntent } from '../comments/commentIntent';

/**
 * The JSON body of the user commands on the request detail. Each intent is named after its `allowedActions` value.
 * `next` opens the next request that waits for the user after the write. The action removes the session draft
 * `draftKey` when the write succeeds (D109).
 */
export type RequestCommandIntent = (
    | { intent: 'verify'; input: OptionalNoteInput; next?: boolean }
    | { intent: 'reopen'; input: RequiredNoteInput }
    | { intent: 'mark_wont_do'; input: WontDoInput }
    | { intent: 'release'; input: OptionalNoteInput }
    | { intent: 'approve_proposal'; input: ApproveProposalInput; next?: boolean }
    | { intent: 'set_plan_requirement'; input: PlanRequirementInput }
    | { intent: 'accept_suggestion'; input: AcceptSuggestionInput; next?: boolean }
    | { intent: 'dismiss_suggestion'; input: DismissSuggestionInput }
    | { intent: 'set_title'; input: TitleInput }
    | { intent: 'set_type'; input: TypeInput }
    | { intent: 'set_group'; input: GroupInput }
) & { draftKey?: string };

/**
 * The bulk decision of the request list: Q21 or Q22 per request, in order. The action removes the session draft
 * `draftKey` only when every write succeeds.
 */
export type SuggestionsIntent = (
    | { intent: 'accept_suggestions'; requestIds: Ulid[]; input: AcceptSuggestionInput }
    | { intent: 'dismiss_suggestions'; requestIds: Ulid[]; input: DismissSuggestionInput }
) & { draftKey?: string };

/** A `ThreadBox` reply submits the `reply` intent of {@link CommentIntent}. */
export type RequestIntent = RequestCommandIntent | Extract<CommentIntent, { intent: 'reply' }>;
