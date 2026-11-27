import { FakeRepositories } from './support/fakeRepositories';
import { expect, test } from './support/test';

test.describe('SettingsSkillInstall', () => {
    test('Agent skill shows the install command of each skill with its own copy button', async ({ page, api }) => {
        new FakeRepositories(api);

        await page.goto('/settings');

        const section = page.getByRole('region', { name: 'Agent skill' });
        for (const [name, url] of [
            ['slopmower', api.me.links.skillUrl],
            ['slopmower-issues', api.me.links.issuesSkillUrl],
        ]) {
            const skill = section.getByRole('group', { name, exact: true });
            await expect(skill.locator('pre')).toHaveText(`curl -fsSL ${url} --create-dirs -o .claude/skills/${name}/SKILL.md`);
            await expect(skill.getByRole('button', { name: 'Copy command' })).toHaveCount(1);
        }
    });
});
