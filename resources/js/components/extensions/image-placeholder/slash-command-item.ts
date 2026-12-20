import type { SlashCommandSuggestionItem } from "@/components/block-editor/extensions";

/** Slash command item for the block editor menu. */
export const imagePlaceholderSlashCommandItem: SlashCommandSuggestionItem = {
  command: ({ editor, range }) => {
    editor.chain().focus().deleteRange(range).insertImagePlaceholder().run();
  },
  description: "Upload an image.",
  id: "image",
  keywords: ["image", "img", "picture", "photo", "screenshot"],
  title: "Image",
};
