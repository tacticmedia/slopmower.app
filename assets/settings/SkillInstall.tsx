import { Heading } from '@primer/react';
import { CopyButton } from '../layout/CopyButton';
import { HelpLink } from '../layout/HelpLink';
import { HELP } from '../layout/helpLinks';
import styles from './Settings.module.css';
import { skillInstallCommand } from './skillInstallCommand';

export function SkillInstall({ skillUrl, issuesSkillUrl }: { skillUrl: string; issuesSkillUrl: string }) {
    const skills = [
        { name: 'slopmower', purpose: 'The agent works through the change requests of your reviews.', url: skillUrl },
        { name: 'slopmower-issues', purpose: 'The agent tracks its work as issues of a project.', url: issuesSkillUrl },
    ];

    return (
        <section className={styles.pageSection} aria-labelledby="skill-install-title">
            <Heading as="h2" id="skill-install-title" className={styles.pageSectionTitle}>
                Agent skill
            </Heading>
            <p className={styles.note}>
                Run each command in the root of your repository to install the Slopmower skills.{' '}
                <HelpLink href={HELP.connectYourAgent}>Connect your agent</HelpLink> shows every step.
            </p>
            {skills.map(({ name, purpose, url }) => {
                const command = skillInstallCommand(name, url);

                return (
                    <div key={name} role="group" aria-labelledby={`skill-install-${name}`} className={styles.section}>
                        <div className={styles.sectionHeader}>
                            <Heading as="h3" id={`skill-install-${name}`} className={styles.pageSectionTitle}>
                                {name}
                            </Heading>
                            <CopyButton text={command} label="Copy command" />
                        </div>
                        <p className={styles.note}>{purpose}</p>
                        <pre className={styles.code}>
                            <code>{command}</code>
                        </pre>
                    </div>
                );
            })}
        </section>
    );
}
