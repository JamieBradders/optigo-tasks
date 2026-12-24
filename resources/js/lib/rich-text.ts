import { Editor, getExtensionField } from '@tiptap/core';
import type { Extensions, JSONContent, MarkdownTokenizer } from '@tiptap/core';
import { FileHandler } from '@tiptap/extension-file-handler';
import { Image } from '@tiptap/extension-image';
import { Placeholder } from '@tiptap/extension-placeholder';
import { TaskItem } from '@tiptap/extension-task-item';
import { TaskList } from '@tiptap/extension-task-list';
import { StarterKit } from '@tiptap/starter-kit';
import { ImagePlaceholder } from '@/components/extensions/image-placeholder';
import { Markdown } from '@/components/extensions/markdown';
import { Mention } from '@/components/extensions/mention';
import { insertUploadedImages } from '@/lib/image-uploads';
import type { UploadImage } from '@/lib/image-uploads';
import { membersMatching } from '@/lib/mentions';
import { withExactItemContent } from '@/lib/numbered-lists';
import type { ProjectMember } from '@/types';

/**
 * Images are uploaded and referenced by URL, never embedded as base64 data URLs (ADR 0002). A data URL image is replaced by its alt text when
 * Markdown is loaded, and dropped when HTML is pasted, so it is never saved back.
 */
const ImageByUrl = Image.extend({
    parseMarkdown: (token, helpers) =>
        /^\s*data:/i.test(token.href ?? '')
            ? []
            : helpers.createNode('image', {
                  src: token.href,
                  title: token.title,
                  alt: token.text,
              }),
}).configure({ allowBase64: false });

/**
 * Text at the start of a line that Markdown would read as a heading, a list, a divider, an underline that makes the line above a heading,
 * or the row under a table's header. The character to escape comes straight after the first group. Tiptap already escapes the others,
 * such as `*`, `>` and backticks. Tiptap also numbers lists with letters and Roman numerals, so `J. Smith` would be one.
 */
const BLOCK_MARKER =
    /^([ \t]*(?:(?:\d+|[ivxlcdm]+|[a-z]{1,2})(?=[.)](?:\s|$))|(?=#{1,6}(?:\s|$)|[-+](?:\s|$)|-[-|: \t]*$|=+[ \t]*$|[|:][|: \t]*-[-|: \t]*$)))/gim;

/** Four or more columns of space before a paragraph's text, which Markdown would read as a code block. */
const CODE_INDENT = /^(?: {4}| {0,3}\t)(?=[ \t]*\S)/;

/** Escape a paragraph's Markdown so that it is read back as a paragraph, whatever its lines start with. */
function escapeBlockMarkers(markdown: string): string {
    return markdown
        .replace(BLOCK_MARKER, '$1\\')
        .replace(CODE_INDENT, (indent) =>
            indent.replace(/^./, (space) => `&#${space.charCodeAt(0)};`),
        );
}

/** Lengthen a code block's three-backtick fences to be longer than any run of backticks in its code, so that no line of it ends the block. */
function lengthenFences(markdown: string, code: string): string {
    const longestRun = Math.max(
        0,
        ...Array.from(code.matchAll(/`+/g), ([run]) => run.length),
    );
    const extra = '`'.repeat(Math.max(0, longestRun - 2));

    return `${extra}${markdown}${extra}`;
}

/** Tiptap's standard formatting, with paragraphs, code blocks and numbered lists corrected so that they reopen as they were written. */
const SafelySavedStarterKit = StarterKit.extend({
    addExtensions() {
        return (this.parent?.() ?? []).map((extension) => {
            if (extension.name === 'paragraph') {
                return extension.extend({
                    renderMarkdown(node, helpers, context) {
                        return escapeBlockMarkers(
                            this.parent?.(node, helpers, context) ?? '',
                        );
                    },
                });
            }

            if (extension.name === 'codeBlock') {
                return extension.extend({
                    renderMarkdown(node, helpers, context) {
                        return lengthenFences(
                            this.parent?.(node, helpers, context) ?? '',
                            helpers.renderChildren(node.content ?? []),
                        );
                    },
                });
            }

            if (extension.name === 'orderedList') {
                const tokenizer = getExtensionField<MarkdownTokenizer>(
                    extension,
                    'markdownTokenizer',
                );

                return extension.extend({
                    markdownTokenizer: withExactItemContent(tokenizer),
                });
            }

            return extension;
        });
    },
});

/**
 * The one extension set behind every rich text editor and read-only renderer. Rich text is stored as Markdown (ADR 0002), so it only
 * offers formatting Markdown can represent, and every editor on a page shares it because Tiptap shares Markdown tokenizers between them.
 *
 * Given an uploader, it also lets images be pasted, dropped, or chosen in an image placeholder. Each one is uploaded and inserted by URL.
 * Typing `@` offers the given Members to mention. A Mention is stored as `[mention id="…" label="…"]` and rendered as a chip.
 */
export function richTextExtensions({
    placeholder = '',
    uploadImage,
    members = [],
}: {
    placeholder?: string;
    uploadImage?: UploadImage;
    members?: ProjectMember[];
} = {}): Extensions {
    return [
        SafelySavedStarterKit.configure({
            underline: false,
            link: {
                openOnClick: false,
                defaultProtocol: 'https',
            },
        }),
        TaskList,
        TaskItem.configure({ nested: true }),
        ImageByUrl,
        Placeholder.configure({ placeholder }),
        Mention.configure({
            items: (query) => membersMatching(members, query),
            // Rich text is edited inside the Task dialog. Outside the dialog, the menu could not be clicked and clicking it would close the
            // dialog, so it is mounted inside it, falling back to the page body when there is no dialog.
            suggestion: { container: '[role="dialog"]' },
        }),
        Markdown.configure({ pasteMarkdown: true }),
        ...(uploadImage === undefined
            ? []
            : imageUploadExtensions(uploadImage)),
    ];
}

/**
 * Upload pasted and dropped images, and offer the image placeholder. A paste that carries both files and formatted text, as one from a
 * word processor or spreadsheet does, is pasted as text; a paste of only an image, as a screenshot or an image copied from a page is, is
 * uploaded.
 */
function imageUploadExtensions(upload: UploadImage): Extensions {
    return [
        FileHandler.configure({
            consumePasteEvent: true,
            onPaste: (editor, files, html) => {
                if (html !== undefined && hasText(html)) {
                    editor.view.pasteHTML(html);

                    return;
                }

                void insertUploadedImages({ editor, files, upload });
            },
            onDrop: (editor, files, position) => {
                void insertUploadedImages({ editor, files, upload, position });
            },
        }),
        ImagePlaceholder.configure({ upload }),
    ];
}

/** Whether pasted HTML has any text in it, rather than only an image. */
function hasText(html: string): boolean {
    const body = new DOMParser().parseFromString(html, 'text/html').body;

    return (body.textContent ?? '').trim() !== '';
}

/**
 * Parse stored Markdown into a document for read-only rendering. It goes through a headless editor built from the shared extension set,
 * so the renderer shows exactly what the editor would load.
 */
export function markdownToDocument(markdown: string): JSONContent {
    const editor = new Editor({
        element: null,
        extensions: richTextExtensions(),
        content: markdown,
        contentType: 'markdown',
    });

    const document = editor.getJSON();
    editor.destroy();

    return document;
}
