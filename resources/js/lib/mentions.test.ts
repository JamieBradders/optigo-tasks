import { describe, expect, it } from 'vitest';
import { membersMatching } from '@/lib/mentions';

const members = [
    { id: 7, name: 'Ada Lovelace' },
    { id: 8, name: 'Grace Hopper' },
    { id: 9, name: 'Alan Turing' },
];

describe('members matching what is typed after @', () => {
    it.each([
        ['nothing typed', '', ['Ada Lovelace', 'Grace Hopper', 'Alan Turing']],
        ['the start of a first name', 'Al', ['Alan Turing']],
        ['part of a surname', 'hop', ['Grace Hopper']],
        ['different case', 'LOVE', ['Ada Lovelace']],
        ['a letter in several names', 'r', ['Grace Hopper', 'Alan Turing']],
        ['no name', 'linus', []],
    ])('offers members for %s', (_, query, names) => {
        expect(
            membersMatching(members, query).map((item) => item.label),
        ).toEqual(names);
    });

    it('offers each member by id and name, as a Mention stores them', () => {
        expect(membersMatching(members, 'ada')).toEqual([
            { id: '7', label: 'Ada Lovelace' },
        ]);
    });
});
