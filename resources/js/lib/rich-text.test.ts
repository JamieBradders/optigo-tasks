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

/** The document after it has been saved and opened again five times, as when a Member keeps editing another part of it. */
function saveAndReopenFiveTimes(...content: JSONContent[]): {
    written: JSONContent;
    reopened: JSONContent;
} {
    const { written, reopened } = saveAndReopen(...content);
    let latest = reopened;

    for (let save = 2; save <= 5; save++) {
        latest = saveAndReopen(...(latest.content ?? [])).reopened;
    }

    return { written, reopened: latest };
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

function numberedList(start: number, ...items: JSONContent[][]): JSONContent {
    return {
        type: 'orderedList',
        attrs: { start, type: null },
        content: items.map((content) => ({ type: 'listItem', content })),
    };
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
        'J. Smith',
        'a) hello',
        'iv. hello',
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

describe('numbered lists saved again and again', () => {
    const contents: [string, JSONContent[]][] = [
        [
            'a code block with indented and blank lines',
            [codeBlock('if (dry) {\n    paint();\n\n    wait();\n}')],
        ],
        ['a code block of numbered lines', [codeBlock('1. Sand\n2. Paint')]],
        [
            'three more paragraphs',
            [paragraph('Second'), paragraph('Third'), paragraph('Fourth')],
        ],
        [
            'a code block between paragraphs',
            [paragraph('Before'), codeBlock('paint();'), paragraph('After')],
        ],
        [
            'a paragraph after a nested numbered list',
            [numberedList(1, [paragraph('Nested')]), paragraph('After')],
        ],
        [
            'a nested numbered list that starts at 9 below a paragraph',
            [paragraph('Second'), numberedList(9, [paragraph('Nested')])],
        ],
        [
            'a nested numbered list that starts at 9 below a quote',
            [
                quote(paragraph('Second')),
                numberedList(9, [paragraph('Nested')]),
            ],
        ],
        [
            'formatted text in later paragraphs',
            [
                {
                    type: 'paragraph',
                    content: [
                        { type: 'text', text: 'Use ' },
                        {
                            type: 'text',
                            text: 'sand',
                            marks: [{ type: 'bold' }],
                        },
                        { type: 'text', text: ' and ' },
                        {
                            type: 'text',
                            text: 'paint()',
                            marks: [{ type: 'code' }],
                        },
                    ],
                },
                paragraph('Above', '# below'),
            ],
        ],
        [
            'a code block with a numbered line between lines of backticks',
            [codeBlock('```\n````\n9. Paint\n```')],
        ],
        [
            'a code block with a numbered line below another line',
            [codeBlock('Steps\n9. Paint')],
        ],
        [
            'a nested numbered list with its own code and paragraphs',
            [
                numberedList(
                    1,
                    [paragraph('Nested'), codeBlock('paint();')],
                    [paragraph('One'), paragraph('Two'), paragraph('Three')],
                ),
            ],
        ],
    ];

    describe.each([1, 9, 10, 100])('numbered from %i', (start) => {
        it.each(contents)('keep %s', (_, content) => {
            const list = numberedList(
                start,
                [paragraph('First'), ...content],
                [paragraph('Last')],
            );
            const { written, reopened } = saveAndReopenFiveTimes(
                list,
                quote(list),
                bulletedList(paragraph('Outer'), list),
                numberedList(1, [paragraph('Outer'), list]),
            );

            expect(reopened).toEqual(written);
        });
    });

    it('keep empty items', () => {
        const { written, reopened } = saveAndReopenFiveTimes(
            numberedList(
                1,
                [{ type: 'paragraph' }],
                [paragraph('Sand')],
                [{ type: 'paragraph' }],
                [paragraph('Paint')],
            ),
        );

        expect(reopened).toEqual(written);
    });

    it('stay the same inside a task list', () => {
        const { written, reopened } = saveAndReopenFiveTimes({
            type: 'taskList',
            content: [
                {
                    type: 'taskItem',
                    attrs: { checked: false },
                    content: [
                        paragraph('Outer'),
                        numberedList(1, [
                            paragraph('First'),
                            paragraph('Second'),
                            paragraph('Third'),
                            codeBlock('if (dry) {\n    paint();\n}'),
                        ]),
                    ],
                },
            ],
        });

        expect(reopened).toEqual(written);
    });

    it.each([
        [
            'nested bullets',
            '1. Sand\n  - Coarse\n    - Slowly',
            '1. Sand\n   - Coarse\n     - Slowly',
        ],
        [
            'nested numbers',
            '10. Sand\n  1. Coarse\n    1. Slowly',
            '10. Sand\n    1. Coarse\n       1. Slowly',
        ],
        [
            'indented code',
            '1. Sand\n  ```\n  if\n    x\n  ```',
            '1. Sand\n   ```\n   if\n     x\n   ```',
        ],
    ])(
        'keep %s that were indented by less than the item',
        (_, stored, saved) => {
            expect(roundTrip(stored)).toBe(saved);
        },
    );

    it.each([
        ['formatting', '1. **Sand** the `door`\n2. Paint it'],
        ['a nested bulleted list', '1. Sand\n   - Coarse\n   - Fine\n2. Paint'],
        ['a start other than 1', '5. Sand\n6. Paint'],
        ['letters', 'a. Sand\nb. Paint'],
    ])('keep %s unchanged', (_, markdown) => {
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
