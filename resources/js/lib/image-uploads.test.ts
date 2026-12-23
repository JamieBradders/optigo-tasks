import { Editor } from '@tiptap/core';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { insertUploadedImages, isUploadingImages } from '@/lib/image-uploads';
import { richTextExtensions } from '@/lib/rich-text';

const screenshot = (): File =>
    new File(['pixels'], 'screenshot.png', { type: 'image/png' });

describe('knowing whether images are still uploading into an editor', () => {
    let editor: Editor;

    beforeEach(() => {
        editor = new Editor({
            element: null,
            extensions: richTextExtensions(),
            content: 'Here is the bug:',
            contentType: 'markdown',
        });

        // Tiptap calls an editor without a page element destroyed, and images are not inserted into a destroyed editor.
        vi.spyOn(editor, 'isDestroyed', 'get').mockReturnValue(false);
        vi.stubGlobal('requestAnimationFrame', vi.fn());
    });

    afterEach(() => {
        editor.destroy();
        vi.unstubAllGlobals();
    });

    it('is uploading from the paste until the image is in the document', async () => {
        const upload = Promise.withResolvers<string>();

        expect(isUploadingImages(editor)).toBe(false);

        const inserted = insertUploadedImages({
            editor,
            files: [screenshot()],
            upload: () => upload.promise,
        });

        expect(isUploadingImages(editor)).toBe(true);

        let markdownWhenFinished: string | undefined;
        editor.on('transaction', () => {
            if (!isUploadingImages(editor)) {
                markdownWhenFinished ??= editor.getMarkdown();
            }
        });
        upload.resolve('/images/screenshot.png');
        await inserted;

        expect(isUploadingImages(editor)).toBe(false);
        expect(markdownWhenFinished).toContain(
            '![screenshot](/images/screenshot.png)',
        );
    });

    it('is uploading until the last of several uploads finishes', async () => {
        const first = Promise.withResolvers<string>();
        const second = Promise.withResolvers<string>();
        const inserts = [first, second].map((upload) =>
            insertUploadedImages({
                editor,
                files: [screenshot()],
                upload: () => upload.promise,
            }),
        );

        first.resolve('/images/first.png');
        await inserts[0];

        expect(isUploadingImages(editor)).toBe(true);

        second.resolve('/images/second.png');
        await inserts[1];

        expect(isUploadingImages(editor)).toBe(false);
    });

    it('is no longer uploading once an upload fails', async () => {
        await insertUploadedImages({
            editor,
            files: [screenshot()],
            upload: () => Promise.reject(new Error('The upload failed.')),
        });

        expect(isUploadingImages(editor)).toBe(false);
        expect(editor.getMarkdown()).toBe('Here is the bug:');
    });
});
