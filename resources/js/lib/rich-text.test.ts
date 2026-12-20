import { Editor } from '@tiptap/core';
import { describe, expect, it } from 'vitest';
import { renderToHTMLString } from '@tiptap/static-renderer';
import { markdownToDocument, richTextExtensions } from '@/lib/rich-text';

/** Load Markdown into an editor built from the shared extension set, as the description editor does, and save it back out. */
function roundTrip(markdown: string): string {
    const editor = new Editor({
        element: null,
        extensions: richTextExtensions(),
        content: markdown,
        contentType: 'markdown',
    });

    const saved = editor.getMarkdown();
    editor.destroy();

    return saved;
}

describe('rich text Markdown round trip', () => {
    it.each([
        ['headings', '# Release plan\n\n## Before launch\n\n### Checks'],
        ['paragraphs', 'First paragraph.\n\nSecond paragraph.'],
        ['bold', 'Ship it **today**.'],
        ['italic', 'Ship it *today*.'],
        ['strikethrough', 'Ship it ~~tomorrow~~ today.'],
        ['inline code', 'Run `composer install` first.'],
        ['code blocks', '```\ncomposer install\n```'],
        ['code blocks with a language', "```php\necho 'Hello';\n```"],
        ['quotes', '> Ship small, ship often.'],
        ['bulleted lists', '- Write the notes\n- Book the venue'],
        [
            'nested bulleted lists',
            '- Write the notes\n  - Draft\n  - Review\n- Book the venue',
        ],
        ['numbered lists', '1. Write the notes\n2. Book the venue'],
        ['task lists', '- [ ] Write the notes\n- [x] Book the venue'],
        ['links', 'Read the [release notes](https://example.com/notes).'],
        ['dividers', 'Above\n\n---\n\nBelow'],
        ['images', '![Screenshot](/projects/12/images/a1b2c3.png)'],
        [
            'images with a title',
            '![Screenshot](/projects/12/images/a1b2c3.png "The board")',
        ],
        [
            'images between paragraphs',
            'Before\n\n![Screenshot](/projects/12/images/a1b2c3.png)\n\nAfter',
        ],
        ['mentions', 'Ask [mention id="7" label="Ada Lovelace"] to review.'],
        [
            'mentions with quotes and brackets in the label',
            'Thanks [mention id="7" label="Ada &quot;The Countess&quot; &#91;PM&#93;"].',
        ],
        [
            'mentions in lists',
            '- [ ] [mention id="7" label="Ada Lovelace"] drafts\n- [ ] [mention id="8" label="Grace Hopper"] reviews',
        ],
    ])('keeps %s unchanged', (_, markdown) => {
        expect(roundTrip(markdown)).toBe(markdown);
    });

    it('replaces images embedded as data URLs with their alt text', () => {
        expect(
            roundTrip(
                'Before\n\n![Screenshot](data:image/png;base64,iVBORw0KGgo=)\n\nAfter',
            ),
        ).toBe('Before\n\nScreenshot\n\nAfter');
    });

    it('keeps a mixed description unchanged', () => {
        const markdown = [
            '## Goal',
            '',
            'Make the board **faster** to scan, see [the brief](https://example.com/brief).',
            '',
            '- [x] Measure the current load time',
            '- [ ] Cache the `tasks` query',
            '',
            '> Keep it under 200ms.',
            '',
            '---',
            '',
            '1. Profile',
            '2. Fix',
        ].join('\n');

        expect(roundTrip(markdown)).toBe(markdown);
    });
});

describe('rich text read-only rendering', () => {
    it('renders a mention as a chip showing the member name', () => {
        const html = renderToHTMLString({
            content: markdownToDocument(
                'Ask [mention id="7" label="Ada Lovelace"] to review.',
            ),
            extensions: richTextExtensions(),
        });

        expect(html).toContain('data-type="mention"');
        expect(html).toContain('data-id="7"');
        expect(html).toContain('>@Ada Lovelace</span>');
        expect(html).not.toContain('[mention');
    });
});
