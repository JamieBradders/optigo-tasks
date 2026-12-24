import type {
    MarkdownLexerConfiguration,
    MarkdownToken,
    MarkdownTokenizer,
} from '@tiptap/core';

/** Reads no content, for asking Tiptap only whether some Markdown is a numbered list, how it is numbered and where it ends. */
const NO_CONTENT: MarkdownLexerConfiguration = {
    inlineTokens: () => [],
    blockTokens: () => [],
};

/** An item's first line: its indent, its marker such as `10.`, and its text. */
const ITEM_LINE = /^(\s*)(\w+[.)])\s+(.*)$/;

/** A line that starts a new block straight after an item's text, as Tiptap recognises them. Numbered lists are recognised separately. */
const BLOCK_START =
    /^\s*(?:[-+*]\s|#{1,6}(?:\s|$)|>|```|~~~|\$\$|(?:_[ \t]*){3,}$|(?:\*[ \t]*){3,}$)/;

/**
 * Tiptap's numbered list tokenizer, with the content of each item read correctly. Tiptap 3.35 leaves one space of an item's indent on its
 * content, which adds a space to code each time it is saved, and it takes any numbered line inside an item, even in code, as another item.
 */
export function withExactItemContent(
    tiptap: MarkdownTokenizer,
): MarkdownTokenizer {
    const isNumbered = (line: string) =>
        Boolean(tiptap.tokenize(line, [], NO_CONTENT));

    return {
        ...tiptap,
        tokenize(source, tokens, lexer) {
            const list = tiptap.tokenize(source, tokens, NO_CONTENT);

            if (!list?.raw) {
                return undefined;
            }

            return {
                ...list,
                items: splitItems(list.raw.split('\n'), isNumbered).map(
                    (lines) => readItem(lines, isNumbered, lexer),
                ),
            };
        },
    };
}

/** Split a list into the lines of each item. A numbered line indented further than the list itself belongs to the item above it. */
function splitItems(
    lines: string[],
    isNumbered: (line: string) => boolean,
): string[][] {
    const listIndent = indentOf(lines[0]);
    const items: string[][] = [];

    for (const line of lines) {
        if (
            items.length === 0 ||
            (indentOf(line) <= listIndent && isNumbered(line))
        ) {
            items.push([line]);
        } else {
            items[items.length - 1].push(line);
        }
    }

    return items;
}

/** Read an item as a paragraph of the text beside its number, then the blocks below it with the item's indent removed. */
function readItem(
    [firstLine, ...otherLines]: string[],
    isNumbered: (line: string) => boolean,
    lexer: MarkdownLexerConfiguration,
): MarkdownToken {
    const [, indent = '', marker = '', firstText = ''] =
        ITEM_LINE.exec(firstLine) ?? [];
    const contentIndent = indent.length + marker.length + 1;

    const firstBlock = otherLines.findIndex(
        (line) =>
            line.trim() === '' || BLOCK_START.test(line) || isNumbered(line),
    );
    const textEnd = firstBlock === -1 ? otherLines.length : firstBlock;
    const text = [
        firstText,
        ...removeIndent(otherLines.slice(0, textEnd), contentIndent),
    ]
        .join('\n')
        .trim();
    const blocks = separateLists(
        removeIndent(otherLines.slice(textEnd), contentIndent),
        isNumbered,
    )
        .join('\n')
        .trim();

    return {
        type: 'list_item',
        raw: [firstLine, ...otherLines].join('\n'),
        tokens: [
            {
                type: 'paragraph',
                raw: text,
                tokens: lexer.inlineTokens(text),
            },
            // Inside another list, Markdown's own reader calls a paragraph "text", which Tiptap would show without its formatting.
            ...lexer
                .blockTokens(blocks)
                .map((token) =>
                    token.type === 'text'
                        ? { ...token, type: 'paragraph' }
                        : token,
                ),
        ],
    };
}

/** Remove an item's indent from its lines. If any is indented by less, only that much is removed, so they stay in line with each other. */
function removeIndent(lines: string[], contentIndent: number): string[] {
    const shared = Math.min(
        contentIndent,
        ...lines.filter((line) => line.trim() !== '').map(indentOf),
    );

    return lines.map((line) => line.slice(Math.min(indentOf(line), shared)));
}

/**
 * Put a blank line above each numbered line, so that a list always starts there. Without one, Markdown reads a list that does not start
 * at 1 as more of the paragraph or quote above it. Code is left alone.
 */
function separateLists(
    lines: string[],
    isNumbered: (line: string) => boolean,
): string[] {
    let fence: string | undefined;

    return lines.flatMap((line) => {
        const [, backticks] = /^(`{3,}|~{3,})/.exec(line) ?? [];

        if (fence === undefined) {
            fence = backticks;

            return indentOf(line) === 0 && isNumbered(line)
                ? ['', line]
                : [line];
        }

        if (backticks?.startsWith(fence) && line.trimEnd() === backticks) {
            fence = undefined;
        }

        return [line];
    });
}

function indentOf(line: string): number {
    return line.length - line.trimStart().length;
}
