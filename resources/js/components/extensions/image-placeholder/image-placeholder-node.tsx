import type { NodeViewProps } from "@tiptap/react";
import { NodeViewWrapper } from "@tiptap/react";
import { ImageIcon, LoaderCircle } from "lucide-react";
import type { ChangeEvent, DragEvent } from "react";
import { useId, useState } from "react";

import { ACCEPTED_IMAGE_TYPES, trackImageUpload, uploadImages } from "@/lib/image-uploads";
import type { UploadImage } from "@/lib/image-uploads";
import { cn } from "@/lib/utils";

const handleDragOver = (e: DragEvent<HTMLDivElement>) => {
  e.preventDefault();
  e.stopPropagation();
};

/**
 * A Notion-style placeholder for an image, changed from editorcn's to upload files rather than read them into data URLs, and to offer
 * uploads only. Choosing or dropping a file uploads it, and the uploaded image replaces the placeholder. If no image could be uploaded,
 * the placeholder stays so another can be tried.
 */
export const ImagePlaceholderNode = ({
  editor,
  extension,
  getPos,
  node,
  selected,
}: NodeViewProps) => {
  const fileInputId = useId();
  const [isDragActive, setIsDragActive] = useState(false);
  const [isUploading, setIsUploading] = useState(false);
  const upload = extension.options.upload as UploadImage | null;

  const handleFiles = async (files: File[]) => {
    if (upload === null || files.length === 0 || isUploading) {
      return;
    }

    await trackImageUpload(editor, async () => {
      setIsUploading(true);
      const images = await uploadImages(files, upload);
      setIsUploading(false);

      if (images.length === 0 || editor.isDestroyed) {
        return;
      }

      // If the placeholder was deleted while the files uploaded, the images go in at the cursor rather than being lost.
      const pos = getPos();
      const range =
        typeof pos === "number"
          ? { from: pos, to: pos + node.nodeSize }
          : editor.state.selection;

      editor.chain().focus().insertContentAt(range, images).run();
    });
  };

  const handleDragEnter = (e: DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    e.stopPropagation();
    setIsDragActive(true);
  };

  const handleDragLeave = (e: DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    e.stopPropagation();
    setIsDragActive(false);
  };

  const handleDrop = (e: DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    e.stopPropagation();
    setIsDragActive(false);
    void handleFiles([...e.dataTransfer.files]);
  };

  const handleFileInputChange = (e: ChangeEvent<HTMLInputElement>) => {
    void handleFiles([...(e.target.files ?? [])]);
    e.target.value = "";
  };

  return (
    <NodeViewWrapper className="ext-image-placeholder my-2 w-full">
      <div
        contentEditable={false}
        onDragEnter={handleDragEnter}
        onDragLeave={handleDragLeave}
        onDragOver={handleDragOver}
        onDrop={handleDrop}
        className={cn(
          "ext-image-upload-zone rounded-md border border-dashed border-border bg-accent text-[0.875rem] text-accent-foreground [transition:border-color_150ms_ease-out,background-color_150ms_ease-out] hover:bg-secondary",
          isDragActive && "border-primary bg-secondary",
          selected && "shadow-[0_0_0_2px_var(--ring)]"
        )}
      >
        <input
          type="file"
          accept={ACCEPTED_IMAGE_TYPES.join(",")}
          multiple
          disabled={isUploading}
          onChange={handleFileInputChange}
          className="sr-only"
          id={fileInputId}
        />
        <label
          htmlFor={fileInputId}
          aria-busy={isUploading}
          className={cn(
            "flex w-full cursor-pointer items-center gap-3 p-3 select-none [&>svg]:size-6 [&>svg]:shrink-0",
            isUploading && "cursor-progress text-muted-foreground"
          )}
        >
          {isUploading ? <LoaderCircle className="animate-spin" /> : <ImageIcon />}
          <span className="grid">
            <span>{isUploading ? "Uploading…" : "Add an image"}</span>
            {!isUploading && (
              <span className="text-[0.75rem] text-muted-foreground">
                Drag & drop or click to upload. PNG, JPEG, GIF, WebP or AVIF, up to 10 MB.
              </span>
            )}
          </span>
        </label>
      </div>
    </NodeViewWrapper>
  );
};
