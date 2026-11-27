import type { Action, Ulid } from '../api/types/common';

/** The user buttons of the action bar of the request detail, in display order. */
const REQUEST_BUTTONS = ['verify', 'reopen', 'mark_wont_do', 'release'] as const;

export type RequestButton = (typeof REQUEST_BUTTONS)[number];

export const REQUEST_BUTTON_LABELS: Record<RequestButton, string> = {
    verify: 'Resolve conversation',
    reopen: 'Reopen',
    mark_wont_do: "Close as won't do",
    release: 'Unassign',
};

/**
 * `reply` is the reply box and `set_plan_requirement` the plan toggle of the sidebar. Agent actions and actions of a newer
 * server have no button.
 */
export function requestButtons(allowedActions: readonly Action[]): RequestButton[] {
    return REQUEST_BUTTONS.filter((button) => allowedActions.includes(button));
}

/** The decisions on a pending suggestion, in display order. */
const SUGGESTION_BUTTONS = ['accept_suggestion', 'dismiss_suggestion'] as const;

export type SuggestionButton = (typeof SUGGESTION_BUTTONS)[number];

export function suggestionButtons(allowedActions: readonly Action[]): SuggestionButton[] {
    return SUGGESTION_BUTTONS.filter((button) => allowedActions.includes(button));
}

/** The buttons that open a note dialog. */
export const NOTE_BUTTONS = ['reopen', 'mark_wont_do', 'release', 'dismiss_suggestion'] as const;

export type NoteButton = (typeof NOTE_BUTTONS)[number];

export const NOTE_BUTTON_LABELS: Record<NoteButton, string> = {
    reopen: REQUEST_BUTTON_LABELS.reopen,
    mark_wont_do: REQUEST_BUTTON_LABELS.mark_wont_do,
    release: REQUEST_BUTTON_LABELS.release,
    dismiss_suggestion: 'Dismiss',
};

export function noteDraftKey(requestId: Ulid, button: NoteButton): string {
    return `request:${requestId}:${button}`;
}

/** The text of "Edit and accept" (D109). */
export function acceptSuggestionDraftKey(requestId: Ulid): string {
    return `request:${requestId}:accept_suggestion`;
}
