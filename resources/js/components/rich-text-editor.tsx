import type { Editor } from '@tiptap/core';
import { useEditor, useEditorState } from '@tiptap/react';
import { exitSuggestion } from '@tiptap/suggestion';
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
import {
    isMentionActive,
    mentionPluginKey,
} from '@/components/extensions/mention';
import { isUploadingImages } from '@/lib/image-uploads';
import type { UploadImage } from '@/lib/image-uploads';
import { richTextExtensions } from '@/lib/rich-text';
import { cn } from '@/lib/utils';
import type { ProjectMember } from '@/types';
import '@/components/block-editor/style.css';
import '@/components/extensions/mention/style.css';
import '@/components/rich-text.css';

/** The screens on which the editor has a formatting toolbar that sticks to the bottom, as in the block editor's styles. */
const TOUCH_SCREEN = '(hover: none) and (pointer: coarse)';

/** How far from each edge the line being typed is kept, in pixels, so that it is never behind the 49px toolbar. */
const CLEAR_OF_TOOLBAR = { top: 5, right: 5, bottom: 64, left: 5 };

/**
 * A block editor over the given Markdown, built from the shared extension set, with `/` slash commands and Markdown typing shortcuts.
 * Given an uploader, images can be pasted, dropped, or added with the `/` menu's Image command. Typing `@` offers the given Members to
 * mention. Its Markdown is read back with `editor.getMarkdown()`. It takes focus, with the caret at the end, unless `autofocus` is false.
 */
export function useRichTextEditor({
    markdown,
    placeholder,
    uploadImage,
    members,
    autofocus = true,
}: {
    markdown: string;
    placeholder?: string;
    uploadImage?: UploadImage;
    members?: ProjectMember[];
    autofocus?: boolean;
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
        autofocus: autofocus ? 'end' : false,
        editorProps: window.matchMedia(TOUCH_SCREEN).matches
            ? {
                  scrollThreshold: CLEAR_OF_TOOLBAR,
                  scrollMargin: CLEAR_OF_TOOLBAR,
              }
            : {},
    });
}

/**
 * Whether images are still uploading into the editor, kept up to date, so its save button can be disabled until they are in.
 */
export function useIsUploadingImages(editor: Editor | null): boolean {
    return (
        useEditorState({
            editor,
            selector: ({ editor: current }) => isUploadingImages(current),
        }) ?? false
    );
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
 * Give an Esc that a dialog caught to the editor's menus, and say whether it was theirs. An open `/` slash command menu or `@` Mention
 * menu is closed here, because the dialog catches Esc before the editor and must prevent its default to stay open, which stops the editor
 * seeing the key. An Esc in the bubble menu's link field is left to that field.
 */
export function closeEditorMenuOnEscape(
    editor: Editor | null,
    event: KeyboardEvent,
): boolean {
    if (
        event.target instanceof Element &&
        event.target.closest('.block-editor-bubble-menu') !== null
    ) {
        return true;
    }

    if (editor === null) {
        return false;
    }

    if (slashCommandPluginKey.getState(editor.state)?.active === true) {
        exitSuggestion(editor.view, slashCommandPluginKey);

        return true;
    }

    if (isMentionActive(editor.state)) {
        exitSuggestion(editor.view, mentionPluginKey);

        return true;
    }

    return false;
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
    return (
        <BlockEditor
            editor={editor}
            className={cn('text-sm/[1.6]', className)}
        />
    );
}
