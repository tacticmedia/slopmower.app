import { Button, Heading, Link } from '@primer/react';
import { Table } from '@primer/react/experimental';
import { useState } from 'react';
import { useLoaderData, useRouteLoaderData } from 'react-router';
import type { Me } from '../../api/types/me';
import { HelpLink } from '../../layout/HelpLink';
import { HELP } from '../../layout/helpLinks';
import tableStyles from '../../layout/ScrollingTable.module.css';
import { CreateTokenDialog } from '../../settings/CreateTokenDialog';
import { DeleteAccountDialog } from '../../settings/DeleteAccountDialog';
import { PlanSummary } from '../../settings/PlanSummary';
import { RepositoryDataTable } from '../../settings/RepositoryDataTable';
import { ReviewTourSetting } from '../../settings/ReviewTourSetting';
import styles from '../../settings/Settings.module.css';
import { SkillInstall } from '../../settings/SkillInstall';
import { TokenTable } from '../../settings/TokenTable';
import { UsageTable } from '../../settings/UsageTable';
import type { SettingsData } from './settingsData';

export function SettingsRoute() {
    const { tokens, repositories } = useLoaderData<SettingsData>();
    const me = useRouteLoaderData<Me>('root');
    const [creating, setCreating] = useState(false);

    if (undefined === me) {
        throw new Error('The settings route renders inside the root route.');
    }

    return (
        <>
            <Heading as="h1">Settings</Heading>
            <Table.Container className={tableStyles.container}>
                <Table.Title as="h2" id="api-tokens">
                    API tokens
                </Table.Title>
                <Table.Subtitle as="p" id="api-tokens-subtitle">
                    Agents connect to the MCP server with a token. The token name is the agent name. <HelpLink href={HELP.apiTokens} />
                </Table.Subtitle>
                <Table.Actions>
                    <Button variant="primary" onClick={() => setCreating(true)}>
                        Create token
                    </Button>
                </Table.Actions>
                <TokenTable tokens={tokens} labelledBy="api-tokens" describedBy="api-tokens-subtitle" />
            </Table.Container>
            <SkillInstall skillUrl={me.links.skillUrl} issuesSkillUrl={me.links.issuesSkillUrl} />
            <PlanSummary plan={me.plan} />
            <div className={styles.pageSection}>
                <Table.Container className={tableStyles.container}>
                    <Table.Title as="h2" id="usage">
                        Usage
                    </Table.Title>
                    <Table.Subtitle as="p" id="usage-subtitle">
                        The use of your account and the limits of your plan. Requests per review and the size of one repository show the largest open review and the largest
                        repository. <HelpLink href={HELP.usage} />
                    </Table.Subtitle>
                    <UsageTable usage={me.usage} labelledBy="usage" describedBy="usage-subtitle" />
                </Table.Container>
            </div>
            <div className={styles.pageSection}>
                <Table.Container className={tableStyles.container}>
                    <Table.Title as="h2" id="repository-data">
                        Repository data
                    </Table.Title>
                    <Table.Subtitle as="p" id="repository-data-subtitle">
                        Deleting the data of a repository deletes its reviews, its symbol index, and its server clone. <HelpLink href={HELP.repositoryData} />
                    </Table.Subtitle>
                    <RepositoryDataTable repositories={repositories} labelledBy="repository-data" describedBy="repository-data-subtitle" />
                </Table.Container>
            </div>
            <ReviewTourSetting />
            <section className={styles.pageSection} aria-labelledby="delete-account-title">
                <Heading as="h2" id="delete-account-title" className={styles.pageSectionTitle}>
                    Delete account
                </Heading>
                <p className={styles.note}>
                    Deletes your account and all its data. You cannot undo this. <HelpLink href={HELP.deleteAccount} />
                </p>
                <DeleteAccountDialog user={me.user} />
            </section>
            <nav className={styles.pageSection} aria-labelledby="legal-title">
                <Heading as="h2" id="legal-title" className={styles.pageSectionTitle}>
                    Legal and support
                </Heading>
                <p className={styles.linkList}>
                    <Link href={HELP.privacy}>Privacy policy</Link>
                    <Link href={HELP.terms}>Terms of service</Link>
                    <Link href={HELP.support}>Support</Link>
                </p>
            </nav>
            {creating && <CreateTokenDialog repositories={repositories} mcpUrl={me.links.mcpUrl} onClose={() => setCreating(false)} />}
        </>
    );
}
