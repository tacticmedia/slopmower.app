import type { ApprovalMode, IssueApproval, ProjectKey } from './common';

/** A project of the issue tracker (D116). A repository belongs to at most one project. */
export type Project = {
    key: ProjectKey;
    name: string;
    approvalMode: ApprovalMode;
    /** Markdown: which issue needs the user. In `by_issue`, an agent says by it whether a new issue is material (D129, D158). */
    approvalGuidelines: string | null;
    /** In `by_issue`: the approval of a new issue that an agent states as not material (D158). */
    notMaterialApproval: IssueApproval;
    /** In `by_issue`: the approval of a new issue when the agent is not sure whether it is material (D158). */
    unsureApproval: IssueApproval;
    /** The agents of the project use the YOLO features (D148). Only a signed-in user changes it. */
    yoloMode: boolean;
    /** The names of the repositories of the project that the caller sees, in name order. */
    repositories: string[];
};
