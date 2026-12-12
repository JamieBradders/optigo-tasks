import { Editor } from '@tiptap/core';
import type { Extensions, JSONContent } from '@tiptap/core';
import { Placeholder } from '@tiptap/extension-placeholder';
import { TaskItem } from '@tiptap/extension-task-item';
import { TaskList } from '@tiptap/extension-task-list';
import { StarterKit } from '@tiptap/starter-kit';
import { Markdown } from '@/components/extensions/markdown';

/**
 * The one extension set behind every rich text editor and read-only renderer. Rich text is stored as Markdown (ADR 0002), so it only
 * offers formatting Markdown can represent, and every editor on a page shares it because Tiptap shares Markdown tokenizers between them.
 */
export function richTextExtensions({
    placeholder = '',
}: { placeholder?: string } = {}): Extensions {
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
        Placeholder.configure({ placeholder }),
        Markdown.configure({ pasteMarkdown: true }),
    ];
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
