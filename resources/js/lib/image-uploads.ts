import { http } from '@inertiajs/react';
import type { Editor, JSONContent } from '@tiptap/core';
import type { Transaction } from '@tiptap/pm/state';
import { toast } from 'sonner';
import ImageController from '@/actions/App/Http/Controllers/ImageController';
import type { ProjectSummary } from '@/types';

/** Uploads an image file and resolves to the URL it is served from. */
export type UploadImage = (file: File) => Promise<string>;

/** How many uploads are under way for each editor that has any. */
const uploadsUnderWay = new WeakMap<Editor, number>();

/**
 * Whether images are still uploading into the editor. Until they are in the document, saving it would leave them out.
 */
export function isUploadingImages(editor: Editor | null): boolean {
    return editor !== null && (uploadsUnderWay.get(editor) ?? 0) > 0;
}

/**
 * Count the editor as uploading images until the given work, which uploads images and inserts them, is finished. An empty transaction
 * marks each change, so `useEditorState` notices it.
 */
export async function trackImageUpload(
    editor: Editor,
    uploadAndInsert: () => Promise<void>,
): Promise<void> {
    const changeCount = (change: 1 | -1): void => {
        uploadsUnderWay.set(
            editor,
            (uploadsUnderWay.get(editor) ?? 0) + change,
        );

        if (!editor.isDestroyed) {
            editor.view.dispatch(editor.state.tr);
        }
    };

    changeCount(1);

    try {
        await uploadAndInsert();
    } finally {
        changeCount(-1);
    }
}

/** The image types the server accepts: those every browser can show. */
export const ACCEPTED_IMAGE_TYPES = [
    'image/png',
    'image/jpeg',
    'image/gif',
    'image/webp',
    'image/avif',
];

const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

/** Why the server would refuse the file, so it can be refused before it is sent, or null when it is acceptable. */
function imageRefusal(file: File): string | null {
    if (!ACCEPTED_IMAGE_TYPES.includes(file.type)) {
        return 'Images must be PNG, JPEG, GIF, WebP or AVIF files.';
    }

    if (file.size > MAX_IMAGE_BYTES) {
        return 'Images may not be larger than 10 MB.';
    }

    return null;
}

/** An uploader that stores images in the Project, where only its Members can view them. */
export function projectImageUploader(project: ProjectSummary): UploadImage {
    return async (file) => {
        const data = new FormData();
        data.append('image', file);

        try {
            const response = await http.getClient().request({
                method: 'post',
                url: ImageController.store.url({ project }),
                data,
                headers: { Accept: 'application/json' },
            });

            return (JSON.parse(response.data) as { url: string }).url;
        } catch (error) {
            throw new Error(uploadFailureMessage(error));
        }
    };
}

/** The validation message for a refused upload, or a general one when the upload failed for another reason. */
function uploadFailureMessage(error: unknown): string {
    const fallback = 'The image could not be uploaded. Please try again.';
    const body =
        error instanceof Error && 'response' in error
            ? (error.response as { data?: unknown }).data
            : undefined;

    if (typeof body !== 'string') {
        return fallback;
    }

    try {
        const parsed = JSON.parse(body) as {
            errors?: { image?: string[] };
        };

        return parsed.errors?.image?.[0] ?? fallback;
    } catch {
        return fallback;
    }
}

/**
 * Upload image files and insert them at the given position, or in place of the selection. The place is followed through any edits made
 * while the files upload, so the images land where they were pasted or dropped. A file the server would refuse is refused with a message
 * instead, and so is one that fails to upload. Images are only ever inserted by URL, never as data URLs.
 */
export async function insertUploadedImages({
    editor,
    files,
    upload,
    position,
}: {
    editor: Editor;
    files: File[];
    upload: UploadImage;
    position?: number;
}): Promise<void> {
    const { from, to } = editor.state.selection;
    const range = trackRange(editor, {
        from: position ?? from,
        to: position ?? to,
    });

    try {
        await trackImageUpload(editor, async () => {
            const images = await uploadImages(files, upload);

            if (images.length > 0 && !editor.isDestroyed) {
                editor
                    .chain()
                    .focus()
                    .insertContentAt(range.current(), images)
                    .run();
            }
        });
    } finally {
        range.stop();
    }
}

/** Follow a range of the document through every change made to it, until stopped. */
function trackRange(
    editor: Editor,
    initial: { from: number; to: number },
): { current: () => { from: number; to: number }; stop: () => void } {
    let { from, to } = initial;
    const follow = ({ transaction }: { transaction: Transaction }): void => {
        from = transaction.mapping.map(from);
        to = Math.max(from, transaction.mapping.map(to));
    };

    editor.on('transaction', follow);

    return {
        current: () => ({ from, to }),
        stop: () => editor.off('transaction', follow),
    };
}

/** Upload the acceptable files, reporting each refusal and failure, and resolve to image nodes for those that were uploaded, in order. */
export async function uploadImages(
    files: File[],
    upload: UploadImage,
): Promise<JSONContent[]> {
    const uploads = files.map(async (file): Promise<JSONContent | null> => {
        const refusal = imageRefusal(file);

        if (refusal !== null) {
            toast.error(refusal);

            return null;
        }

        const toastId = toast.loading(`Uploading ${file.name}…`);

        try {
            const src = await upload(file);
            toast.dismiss(toastId);

            return { type: 'image', attrs: { src, alt: altText(file) } };
        } catch (error) {
            toast.error(
                error instanceof Error ? error.message : String(error),
                { id: toastId },
            );

            return null;
        }
    });

    return (await Promise.all(uploads)).filter(
        (image): image is JSONContent => image !== null,
    );
}

/** Alt text for an uploaded image: its file name without the extension. */
function altText(file: File): string {
    return file.name.replace(/\.[^.]+$/, '');
}
