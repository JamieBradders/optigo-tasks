import type { Editor } from '@tiptap/core';
import { useEditor } from '@tiptap/react';
import {
    BlockEditor,
    SlashCommand,
    getSlashCommandSuggestion,
} from '@/components/block-editor';
import {
    defaultSlashCommandItems,
    slashCommandPluginKey,
} from '@/components/block-editor/extensions';
import { imagePlaceholderSlashCommandItem } from '@/components/extensions/image-placeholder';
import { isMentionActive } from '@/components/extensions/mention';
import type { UploadImage } from '@/lib/image-uploads';
import { richTextExtensions } from '@/lib/rich-text';
import { cn } from '@/lib/utils';
import type { ProjectMember } from '@/types';
import '@/components/block-editor/style.css';
import '@/components/extensions/mention/style.css';

/**
 * A block editor over the given Markdown, built from the shared extension set, with `/` slash commands and Markdown typing shortcuts.
 * Given an uploader, images can be pasted, dropped, or added with the `/` menu's Image command. Typing `@` offers the given Members to
 * mention. Its Markdown is read back with `editor.getMarkdown()`.
 */
export function useRichTextEditor({
    markdown,
    placeholder,
    uploadImage,
    members,
}: {
    markdown: string;
    placeholder?: string;
    uploadImage?: UploadImage;
    members?: ProjectMember[];
}): Editor | null {
    return useEditor({
        extensions: [
            ...richTextExtensions({ placeholder, uploadImage, members }),
            SlashCommand.configure({
                suggestion: getSlashCommandSuggestion(
                    uploadImage === undefined
                        ? undefined
                        : [
                              ...defaultSlashCommandItems,
                              imagePlaceholderSlashCommandItem,
                          ],
                ),
            }),
        ],
        content: markdown,
        contentType: 'markdown',
        autofocus: 'end',
    });
}

/**
 * Whether the `/` slash command menu or the `@` Mention menu is open, so a key such as Esc belongs to it rather than to anything around
 * the editor.
 */
export function isSuggestionMenuOpen(editor: Editor | null): boolean {
    return (
        editor !== null &&
        (slashCommandPluginKey.getState(editor.state)?.active === true ||
            isMentionActive(editor.state))
    );
}

/**
 * The block editor, with the drag handle and add-block button that appear beside a block on hover. They sit in the editor's own left
 * gutter, so the editor needs no extra padding on that side.
 */
export function RichTextEditor({
    editor,
    className,
}: {
    editor: Editor | null;
    className?: string;
}) {
    return <BlockEditor editor={editor} className={cn('text-sm', className)} />;
}
