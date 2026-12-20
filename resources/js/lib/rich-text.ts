import { Editor } from '@tiptap/core';
import type { Extensions, JSONContent } from '@tiptap/core';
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
        StarterKit.configure({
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
