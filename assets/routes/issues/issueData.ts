import { type ActionFunctionArgs, type LoaderFunctionArgs, type Params, redirect } from 'react-router';
import { actionError, type ActionResult, type InputFailure, inputFailure, refusalReasons, writeResult } from '../../api/actionResult';
import { ApiError, apiGet, apiGetAllPages, apiWrite } from '../../api/client';
import { type ApprovalMode, COMMENT_LABELS, type CommentLabel, ISSUE_CATEGORIES, ISSUE_PARTY_KINDS, ISSUE_STATUSES, type IssueApproval, type IssueCategory, type IssuePartyKind, type IssueStatus } from '../../api/types/common';
import type { ApprovePlanInput, CreateIssueInput, CreateProjectInput, IssueCommentInput, IssueStatusInput, RankIssueInput, UpdateIssueInput, UpdateProjectInput } from '../../api/types/inputs';
import type { IssueComment, IssueCommits, IssueDetail, IssueGraph, IssueSummary, IssueWriteResult } from '../../api/types/issue';
import type { NextCursor, ProjectPage } from '../../api/types/lists';
import type { Project } from '../../api/types/project';
import type { Repository } from '../../api/types/repository';
import { rememberListFilters } from '../../layout/listFilters';
import { removeSessionDraft } from '../../layout/useSessionDraft';
import { encodedRouteParam } from '../encodedRouteParam';
import { allRepositories } from '../repositories/RepositoriesRoute';

/** The JSON body of the writes of the issue page. The action removes the session draft `draftKey` after the write (D109). */
export type IssueIntent =
    | { intent: 'comment'; input: IssueCommentInput; draftKey?: string }
    | { intent: 'approve_plan'; input: ApprovePlanInput }
    | { intent: 'update'; input: UpdateIssueInput; draftKey?: string }
    | { intent: 'set_status'; input: IssueStatusInput; draftKey?: string }
    | { intent: 'release'; input: null };

/** The JSON body of the form of a new issue. The action removes the session drafts `draftKeys` after the write. */
export type NewIssueIntent = { input: CreateIssueInput; draftKeys: string[] };

/** The JSON body of a move in the issue list. */
export type RankIntent = { issueKey: string; input: RankIssueInput };

/** The `sort` of I1 (D137). */
export type IssueSort = 'rank' | 'updated';

/** The choices of the "Activity" menu, each the URL parameter of one activity filter of I1 (D137). */
export const ACTIVITY_FILTERS = [
    { text: 'Any', name: null, value: null },
    { text: 'Last 24 hours', name: 'activeWithinHours', value: '24' },
    { text: 'Last 7 days', name: 'activeWithinHours', value: '168' },
    { text: 'None yet', name: 'noActivity', value: 'true' },
    { text: 'None for 3 days', name: 'idleForHours', value: '72' },
    { text: 'None for 7 days', name: 'idleForHours', value: '168' },
    { text: 'None for 30 days', name: 'idleForHours', value: '720' },
] as const;
export type ActivityFilter = (typeof ACTIVITY_FILTERS)[number];

export type ProjectData = {
    project: Project;
    issues: IssueSummary[];
};

export type ProjectCommentsData = {
    project: Project;
    comments: IssueComment[];
};

export type ProjectGraphData = {
    project: Project;
    graph: IssueGraph;
};

/** P1 has the repository names of each project, and R1 has the IDs: a repository name is unique in a tenant. */
export type ProjectSettingsData = {
    project: Project;
    projects: Project[];
    repositories: Repository[];
};

async function allProjects(signal: AbortSignal): Promise<Project[]> {
    return (await apiGetAllPages<ProjectPage>('/api/v1/projects?limit=500', signal)).items;
}

export function projectsLoader({ request }: LoaderFunctionArgs): Promise<Project[]> {
    return allProjects(request.signal);
}

/** P2. The page becomes the new project. A refused input goes back to the dialog, for its fields. */
export async function projectsAction({ request }: ActionFunctionArgs): Promise<InputFailure | Response> {
    const form = await request.formData();
    const input: CreateProjectInput = { key: String(form.get('key')), name: String(form.get('name')), approvalMode: String(form.get('approvalMode')) as ApprovalMode };

    try {
        return redirect(`/projects/${(await apiWrite<Project>('POST', '/api/v1/projects', input, request.signal)).key}`);
    } catch (error) {
        return inputFailure(error);
    }
}

function projectOf(projects: Project[], params: Params): Project {
    const project = projects.find((known) => known.key === params.projectKey);
    if (undefined === project) {
        throw new ApiError(404, 'not_found', 'The resource does not exist.', null);
    }

    return project;
}

/** No endpoint answers one project, so its name comes from P1. */
export async function newIssueLoader({ request, params }: LoaderFunctionArgs): Promise<Project> {
    return projectOf(await allProjects(request.signal), params);
}

/** I6. The page becomes the new issue. */
export async function newIssueAction({ request, params }: ActionFunctionArgs): Promise<ActionResult | Response> {
    const { input, draftKeys } = (await request.json()) as NewIssueIntent;

    try {
        const issue = await apiWrite<IssueWriteResult>('POST', `/api/v1/projects/${encodedRouteParam(params, 'projectKey')}/issues`, input, request.signal);
        for (const draftKey of draftKeys) {
            removeSessionDraft(draftKey);
        }

        return redirect(`/issues/${issue.key}`);
    } catch (error) {
        return actionError(error);
    }
}

export async function projectSettingsLoader({ request, params }: LoaderFunctionArgs): Promise<ProjectSettingsData> {
    const [projects, repositories] = await Promise.all([allProjects(request.signal), allRepositories(request.signal)]);

    return { project: projectOf(projects, params), projects, repositories };
}

/** P3 with the whole form: the name, the mode, the guidelines and the two approvals by material while they show, YOLO mode, and the checked repositories. */
export async function projectSettingsAction({ request, params }: ActionFunctionArgs): Promise<ActionResult> {
    const form = await request.formData();
    const guidelines = form.get('approvalGuidelines');
    const notMaterialApproval = form.get('notMaterialApproval');
    const unsureApproval = form.get('unsureApproval');
    const input: UpdateProjectInput = {
        name: String(form.get('name')),
        approvalMode: String(form.get('approvalMode')) as ApprovalMode,
        ...(null === guidelines ? {} : { approvalGuidelines: String(guidelines) }),
        ...(null === notMaterialApproval ? {} : { notMaterialApproval: String(notMaterialApproval) as IssueApproval }),
        ...(null === unsureApproval ? {} : { unsureApproval: String(unsureApproval) as IssueApproval }),
        yoloMode: null !== form.get('yoloMode'),
        repositoryIds: form.getAll('repositoryIds').map(String),
    };

    return writeResult(() => apiWrite('PATCH', `/api/v1/projects/${encodedRouteParam(params, 'projectKey')}`, input, request.signal));
}

/** The I1 `status` of the URL. An unknown value is no filter. */
export function statusFilter(search: URLSearchParams): IssueStatus | null {
    const status = search.get('status');

    return ISSUE_STATUSES.find((known) => known === status) ?? null;
}

/** The I1 `category` of the URL. An unknown value is no filter. */
export function categoryFilter(search: URLSearchParams): IssueCategory | null {
    const category = search.get('category');

    return ISSUE_CATEGORIES.find((known) => known === category) ?? null;
}

/** The I1 `waitingForKind` of the URL. An unknown value is no filter. */
export function waitingForFilter(search: URLSearchParams): IssuePartyKind | null {
    const kind = search.get('waitingForKind');

    return ISSUE_PARTY_KINDS.find((known) => known === kind) ?? null;
}

/** The I1 `sort` of the URL. An unknown value is `rank`. */
export function sortFilter(search: URLSearchParams): IssueSort {
    return 'updated' === search.get('sort') ? 'updated' : 'rank';
}

/** The activity filter of the URL. Another value is "Any". */
export function activityFilter(search: URLSearchParams): ActivityFilter {
    return ACTIVITY_FILTERS.find(({ name, value }) => null !== name && search.get(name) === value) ?? ACTIVITY_FILTERS[0];
}

/** The `label` of the URL, for I5 and the thread of an issue. An unknown value is no filter. */
export function labelFilter(search: URLSearchParams): CommentLabel | null {
    const label = search.get('label');

    return COMMENT_LABELS.find((known) => known === label) ?? null;
}

/** Every item of I1 or I5 with the URL filters. Neither has the project, so its name comes from P1. */
async function projectList<Item>({ request, params }: LoaderFunctionArgs, list: 'issues' | 'comments', filters: Record<string, string | null>): Promise<{ project: Project; items: Item[] }> {
    const key = encodedRouteParam(params, 'projectKey');
    const query = Object.entries(filters)
        .flatMap(([name, value]) => (null === value ? [] : [`&${name}=${value}`]))
        .join('');
    const [page, projects] = await Promise.all([
        apiGetAllPages<{ items: Item[]; nextCursor: NextCursor }>(`/api/v1/projects/${key}/${list}?limit=200${query}`, request.signal),
        allProjects(request.signal),
    ]);

    return { project: projectOf(projects, params), items: page.items };
}

export async function projectLoader(args: LoaderFunctionArgs): Promise<ProjectData> {
    rememberListFilters(args.request, `/projects/${encodedRouteParam(args.params, 'projectKey')}`);
    const search = new URL(args.request.url).searchParams;
    const activity = activityFilter(search);
    const filters = { status: statusFilter(search), category: categoryFilter(search), waitingForKind: waitingForFilter(search), sort: 'updated' === sortFilter(search) ? 'updated' : null };
    const { project, items } = await projectList<IssueSummary>(args, 'issues', null === activity.name ? filters : { ...filters, [activity.name]: activity.value });

    return { project, issues: items };
}

/** Every issue of the project, whatever the URL says: I1 with `sort=updated`, because the rank order holds the open issues only (D137). */
export async function projectBoardLoader(args: LoaderFunctionArgs): Promise<ProjectData> {
    const { project, items } = await projectList<IssueSummary>(args, 'issues', { sort: 'updated' });

    return { project, issues: items };
}

/** I13. The loader runs again after it, so the list shows the new order. */
export async function projectAction({ request }: ActionFunctionArgs): Promise<ActionResult> {
    const { issueKey, input } = (await request.json()) as RankIntent;

    return writeResult(() => apiWrite('POST', `/api/v1/issues/${encodeURIComponent(issueKey)}/rank`, input, request.signal), undefined, refusalReasons);
}

/** Without a label it loads the body of every comment of the project. Page the list when a project outgrows that. */
export async function projectCommentsLoader(args: LoaderFunctionArgs): Promise<ProjectCommentsData> {
    rememberListFilters(args.request, `/projects/${encodedRouteParam(args.params, 'projectKey')}/comments`);
    const { project, items } = await projectList<IssueComment>(args, 'comments', { label: labelFilter(new URL(args.request.url).searchParams) });

    return { project, comments: items };
}

/** I9 has no project either, so its name comes from P1. */
export async function projectGraphLoader({ request, params }: LoaderFunctionArgs): Promise<ProjectGraphData> {
    const [graph, projects] = await Promise.all([apiGet<IssueGraph>(`/api/v1/projects/${encodedRouteParam(params, 'projectKey')}/graph`, request.signal), allProjects(request.signal)]);

    return { project: projectOf(projects, params), graph };
}

/** I12, or its error, which shows in the section and keeps the page. */
export type IssueData = IssueDetail & { commits: IssueCommits | ApiError };

/**
 * I2 with the replaced entries and the text of each section version, for the timeline, and I12. The issue panel shares
 * the search of the page behind it, so it remembers no filter (D151, D152).
 */
export async function issuePanelLoader({ request, params }: LoaderFunctionArgs): Promise<IssueData> {
    const issuePath = `/api/v1/issues/${encodedRouteParam(params, 'issueKey')}`;
    const [detail, commits] = await Promise.all([
        apiGet<IssueDetail>(`${issuePath}?history=true`, request.signal),
        apiGet<IssueCommits>(`${issuePath}/commits`, request.signal).catch((error: unknown) => {
            if (error instanceof ApiError) {
                return error;
            }

            throw error;
        }),
    ]);

    return { ...detail, commits };
}

export async function issueLoader(args: LoaderFunctionArgs): Promise<IssueData> {
    rememberListFilters(args.request, `/issues/${encodedRouteParam(args.params, 'issueKey')}`);

    return issuePanelLoader(args);
}

const ISSUE_WRITES: Record<IssueIntent['intent'], { method: 'POST' | 'PATCH'; path: string }> = {
    comment: { method: 'POST', path: '/comments' },
    approve_plan: { method: 'POST', path: '/plan-approval' },
    update: { method: 'PATCH', path: '' },
    set_status: { method: 'POST', path: '/status' },
    release: { method: 'POST', path: '/release' },
};

/**
 * I3, I4, I7, I8, and I11. The loader runs again after each write, also after a refusal, so the page shows the newest issue.
 * A refusal answers only its reasons, because each one shows at its form.
 */
export async function issueAction({ request, params }: ActionFunctionArgs): Promise<ActionResult> {
    const submitted = (await request.json()) as IssueIntent;
    const { method, path } = ISSUE_WRITES[submitted.intent];

    return writeResult(
        () => apiWrite(method, `/api/v1/issues/${encodedRouteParam(params, 'issueKey')}${path}`, submitted.input ?? undefined, request.signal),
        'draftKey' in submitted ? submitted.draftKey : undefined,
        refusalReasons,
    );
}
