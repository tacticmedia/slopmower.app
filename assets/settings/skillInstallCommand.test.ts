import { describe, expect, it } from 'vitest';
import meFixture from '../../docs/specs/fixtures/me.agent.json';
import requestsSpecification from '../../docs/specs/rest-api-requests.md?raw';
import { skillInstallCommand } from './skillInstallCommand';

function specifiedCommand(skillPath: string, skillUrl: string): string {
    const specifiedUrl = `https://<host>${skillPath}`;
    const command = [...requestsSpecification.matchAll(/Install: `(curl [^`]+)`/g)].find((match) => match[1]?.includes(` ${specifiedUrl} `))?.[1];
    if (undefined === command) {
        throw new Error(`docs/specs/rest-api-requests.md has no install command for ${skillPath}.`);
    }

    return command.replace(specifiedUrl, skillUrl);
}

describe('SkillInstallTest', () => {
    it.each([
        ['slopmower', '/docs/skill/install/SKILL.md', meFixture.links.skillUrl],
        ['slopmower-issues', '/docs/skill-issues/install/SKILL.md', meFixture.links.issuesSkillUrl],
    ])('Builds the curl install command of %s from its URL', (skillName, skillPath, skillUrl) => {
        const command = skillInstallCommand(skillName, skillUrl);

        expect(command).toBe(`curl -fsSL https://slopmower.example${skillPath} --create-dirs -o .claude/skills/${skillName}/SKILL.md`);
        expect(command).toBe(specifiedCommand(skillPath, skillUrl));
    });
});
