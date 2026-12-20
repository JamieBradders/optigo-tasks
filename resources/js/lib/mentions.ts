import type { MentionItem } from '@/components/extensions/mention';
import type { ProjectMember } from '@/types';

/**
 * The Members offered by the `@` menu for what has been typed after the `@`: those whose name contains it, ignoring case, in the order
 * given. A Mention stores the Member's id and name, so the id is offered as a string.
 */
export function membersMatching(
    members: ProjectMember[],
    query: string,
): MentionItem[] {
    const search = query.trim().toLocaleLowerCase();

    return members
        .filter((member) => member.name.toLocaleLowerCase().includes(search))
        .map((member) => ({ id: String(member.id), label: member.name }));
}
