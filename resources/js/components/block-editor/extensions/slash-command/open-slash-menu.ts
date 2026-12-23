import type { Editor } from "@tiptap/core";
import type { Transaction } from "@tiptap/pm/state";
import { exitSuggestion } from "@tiptap/suggestion";

import { slashCommandPluginKey } from "./slash-command";

/**
 * Open the slash command menu for a button, at a position in an empty block. The menu only opens for a typed "/", so one is added here, and
 * taken away again if the menu closes without a command being chosen. Pressing anywhere outside the editor and the menu closes it.
 */
export const openSlashMenu = (editor: Editor, position: number): void => {
  editor.chain().focus(position).insertContent("/").run();

  if (!slashCommandPluginKey.getState(editor.state)?.active) {
    return;
  }

  let slashPosition = position;

  const closeOnPressOutside = (event: PointerEvent): void => {
    const target = event.target as Element;

    if (
      !editor.view.dom.contains(target) &&
      !target.closest(".block-editor-slash-menu")
    ) {
      exitSuggestion(editor.view, slashCommandPluginKey);
    }
  };

  const stopWatching = (): void => {
    editor.off("transaction", removeSlashOnceClosed);
    editor.off("destroy", stopWatching);
    document.removeEventListener("pointerdown", closeOnPressOutside, true);
  };

  const removeSlashOnceClosed = ({
    transaction,
  }: {
    transaction: Transaction;
  }): void => {
    slashPosition = transaction.mapping.map(slashPosition, -1);

    if (slashCommandPluginKey.getState(editor.state)?.active) {
      return;
    }

    stopWatching();

    // A chosen command has already taken the "/" away, and anything typed after it is the user's own.
    if (editor.state.doc.resolve(slashPosition).parent.textContent === "/") {
      editor.view.dispatch(
        editor.state.tr.delete(slashPosition, slashPosition + 1)
      );
    }
  };

  editor.on("transaction", removeSlashOnceClosed);
  editor.on("destroy", stopWatching);
  document.addEventListener("pointerdown", closeOnPressOutside, true);
};

/**
 * Open the slash command menu in a new block below the one at a position. A block that is already empty is used instead, whether it is that
 * one or the one below it.
 */
export const openSlashMenuBelow = (editor: Editor, position: number): void => {
  const { doc } = editor.state;
  const block = doc.nodeAt(position);

  if (!block) {
    return;
  }

  if (
    block.isTextblock &&
    !block.type.spec.code &&
    block.content.size === 0
  ) {
    openSlashMenu(editor, position + 1);

    return;
  }

  const below = position + block.nodeSize;
  const blockBelow = doc.nodeAt(below);

  if (blockBelow?.type.name !== "paragraph" || blockBelow.content.size > 0) {
    editor.commands.insertContentAt(below, { type: "paragraph" });
  }

  openSlashMenu(editor, below + 1);
};
