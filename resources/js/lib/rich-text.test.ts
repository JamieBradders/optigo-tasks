import { Editor } from '@tiptap/core';
import type { JSONContent } from '@tiptap/core';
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

/** What a Member wrote in the editor, and the same document after it is saved as Markdown and opened again. */
function saveAndReopen(...content: JSONContent[]): {
    written: JSONContent;
    reopened: JSONContent;
} {
    const editor = new Editor({
        element: null,
        extensions: richTextExtensions(),
        content: { type: 'doc', content },
    });

    const written = editor.getJSON();
    const saved = editor.getMarkdown();
    editor.destroy();

    return { written, reopened: markdownToDocument(saved) };
}

/** A paragraph with a hard break (Shift+Enter) between its lines. */
function paragraph(...lines: string[]): JSONContent {
    return {
        type: 'paragraph',
        content: lines.flatMap((text, index) => [
            ...(index === 0 ? [] : [{ type: 'hardBreak' }]),
            { type: 'text', text },
        ]),
    };
}

function codeBlock(code: string, language: string | null = null): JSONContent {
    return {
        type: 'codeBlock',
        attrs: { language },
        content: [{ type: 'text', text: code }],
    };
}

function bulletedList(...content: JSONContent[]): JSONContent {
    return { type: 'bulletList', content: [{ type: 'listItem', content }] };
}

function quote(...content: JSONContent[]): JSONContent {
    return { type: 'blockquote', content };
}

describe('plain text that looks like Markdown', () => {
    const lines = [
        '# hello',
        '###### hello',
        '#',
        '   # hello',
        '1. hello',
        '2026. A year to remember',
        '1) hello',
        '1.',
        '- hello',
        '- [ ] hello',
        '-',
        '+ hello',
        '---',
        '- - -',
        '===',
        '    four spaces first',
        '\ta tab first',
        '* hello',
        '***',
        '> hello',
        '```',
        '~~~',
    ];

    it.each(lines)('stays a paragraph: %s', (line) => {
        const { written, reopened } = saveAndReopen(paragraph(line));

        expect(reopened).toEqual(written);
    });

    it.each(lines)('stays on its own line in a paragraph: %s', (line) => {
        const { written, reopened } = saveAndReopen(paragraph('Above', line));

        expect(reopened).toEqual(written);
    });

    it.each(lines)('stays a paragraph in a quote: %s', (line) => {
        const { written, reopened } = saveAndReopen(quote(paragraph(line)));

        expect(reopened).toEqual(written);
    });

    // Markdown drops the spaces at the start of a list item, so only lines without them come back exactly as written.
    it.each(lines.filter((line) => line === line.trimStart()))(
        'stays a paragraph in a list: %s',
        (line) => {
            const { written, reopened } = saveAndReopen(
                bulletedList(paragraph(line)),
            );

            expect(reopened).toEqual(written);
        },
    );

    it('stays a paragraph when the text after the marker is formatted', () => {
        const { written, reopened } = saveAndReopen({
            type: 'paragraph',
            content: [
                { type: 'text', text: '# ' },
                { type: 'text', text: 'hello', marks: [{ type: 'bold' }] },
            ],
        });

        expect(reopened).toEqual(written);
    });

    it('does not become a table', () => {
        const { written, reopened } = saveAndReopen(
            paragraph('Paint | Coats', '--- | ---', 'Green | 2'),
            paragraph('| Paint | Coats |', '| :-- | --: |', '| Green | 2 |'),
        );

        expect(reopened).toEqual(written);
    });

    it.each(['#hello', '.env', '-5 degrees', '3.5 litres', 'Shed - #2'])(
        'is saved without escaping when it is not Markdown: %s',
        (text) => {
            expect(roundTrip(text)).toBe(text);
        },
    );
});

describe('code blocks containing backticks', () => {
    it.each([
        ['a line of three backticks', 'before\n```\nafter'],
        ['only three backticks', '```'],
        ['a longer line of backticks', 'before\n`````\nafter'],
        ['indented backticks', 'before\n  ```\nafter'],
        ['a fenced block with a language', '```php\necho 1;\n```'],
        ['backticks within a line', 'const fence = ```;'],
    ])('stay one code block: %s', (_, code) => {
        const { written, reopened } = saveAndReopen(
            codeBlock(code),
            codeBlock(code, 'md'),
            bulletedList(paragraph('Example'), codeBlock(code)),
            quote(codeBlock(code)),
        );

        expect(reopened).toEqual(written);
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
