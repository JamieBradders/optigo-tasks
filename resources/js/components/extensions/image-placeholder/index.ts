import { mergeAttributes, Node, ReactNodeViewRenderer } from "@tiptap/react";
import type { CommandProps } from "@tiptap/core";

import type { UploadImage } from "@/lib/image-uploads";
import { ImagePlaceholderNode } from "./image-placeholder-node";

export { imagePlaceholderSlashCommandItem } from "./slash-command-item";

export interface ImagePlaceholderOptions {
  HTMLAttributes: Record<string, unknown>;
  // Uploads a chosen or dropped file and resolves to its URL. Images are inserted by URL, never as data URLs.
  upload: UploadImage | null;
}

declare module "@tiptap/core" {
  interface Commands<ReturnType> {
    imagePlaceholder: {
      insertImagePlaceholder: () => ReturnType;
    };
  }
}

export const ImagePlaceholder = Node.create<ImagePlaceholderOptions>({
  addCommands() {
    return {
      insertImagePlaceholder:
        () =>
        ({ chain, state }: CommandProps) => {
          const { from } = state.selection;
          const node = this.type.create();
          return chain()
            .insertContentAt(from, node.toJSON())
            .setTextSelection(from + node.nodeSize)
            .run();
        },
    };
  },
  addNodeView() {
    return ReactNodeViewRenderer(ImagePlaceholderNode, {
      // The placeholder handles its own drops and file picker. Without this, the editor's file handler would take a file dropped on it
      // and insert the image beside it, and a click on the picker would select the node instead of opening it.
      stopEvent: ({ event }) =>
        event.type === "drop" ||
        event.type.startsWith("drag") ||
        (event.target instanceof Element &&
          event.target.closest("label, input") !== null),
    });
  },
  addOptions() {
    return {
      HTMLAttributes: {},
      upload: null,
    };
  },
  atom: true,
  group: "block",
  name: "imagePlaceholder",
  parseHTML() {
    return [{ tag: `div[data-type="${this.name}"]` }];
  },
  renderHTML({ HTMLAttributes }) {
    return [
      "div",
      mergeAttributes(this.options.HTMLAttributes, HTMLAttributes, {
        "data-type": this.name,
      }),
    ];
  },
  // A placeholder that was never filled has nothing to save.
  renderMarkdown: () => "",
});
