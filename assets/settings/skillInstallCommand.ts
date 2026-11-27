/**
 * The install commands of docs/specs/rest-api-requests.md section 7. The directory name equals the skill name.
 */
export function skillInstallCommand(skillName: string, skillUrl: string): string {
    return `curl -fsSL ${skillUrl} --create-dirs -o .claude/skills/${skillName}/SKILL.md`;
}
