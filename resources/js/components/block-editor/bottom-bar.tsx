import type { Editor } from "@tiptap/react";
import { useEffect, useRef } from "react";

import { LinkSelector } from "./bubble-menu/link-selector";
import { NodeSelector } from "./bubble-menu/node-selector";
import { TextButtons } from "./bubble-menu/text-buttons";
import { useOptionalBlockEditorContext } from "./core/context";
import { openSlashMenuBelow } from "./extensions";
import { Button, Separator } from "./ui";
import { Plus } from "lucide-react";

export interface BottomBarProps {
  editor: Editor;
}

const SCROLLABLE = /auto|scroll|overlay|hidden/;

const findScrollParent = (element: HTMLElement) => {
  for (
    let parent = element.parentElement;
    parent && parent !== document.body && parent !== document.documentElement;
    parent = parent.parentElement
  ) {
    if (SCROLLABLE.test(getComputedStyle(parent).overflowY)) {
      return parent;
    }
  }
  return null;
};

export const BottomBar = ({ editor }: BottomBarProps) => {
  const barRef = useRef<HTMLDivElement>(null);
  const items = useOptionalBlockEditorContext()?.bubbleMenuItems;

  useEffect(() => {
    const viewport = window.visualViewport;
    const bar = barRef.current;
    if (!viewport || !bar) {
      return;
    }
    const scroller = findScrollParent(bar);
    let frame = 0;
    const update = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        // While a dialog slides in, or moves along with the keyboard, the bar is not yet where it will end up. It is measured once that ends.
        if (
          document.documentElement.hasAttribute("data-keyboard-moving") ||
          bar.closest('[role="dialog"]')?.getAnimations().length
        ) {
          return;
        }
        const bottom = scroller
          ? scroller.getBoundingClientRect().top +
            scroller.clientTop +
            scroller.clientHeight
          : window.innerHeight;
        const inset = bottom - viewport.offsetTop - viewport.height;
        bar.style.setProperty(
          "--block-editor-keyboard-inset",
          `${Math.max(0, inset)}px`
        );
      });
    };
    update();
    viewport.addEventListener("resize", update);
    viewport.addEventListener("scroll", update);
    window.addEventListener("scroll", update, { capture: true, passive: true });
    window.addEventListener("animationend", update);
    return () => {
      cancelAnimationFrame(frame);
      viewport.removeEventListener("resize", update);
      viewport.removeEventListener("scroll", update);
      window.removeEventListener("scroll", update, { capture: true });
      window.removeEventListener("animationend", update);
    };
  }, []);

  const handleAdd = () => {
    const { $from } = editor.state.selection;

    if ($from.depth > 0) {
      openSlashMenuBelow(editor, $from.before());
    }
  };

  return (
    <div
      ref={barRef}
      data-editor-dock
      className="block-editor-bottom-bar sticky bottom-(--block-editor-keyboard-inset,0px) z-20 hidden border-t border-border bg-background [timeline-scope:--block-editor-bottom-bar] before:w-6 before:bg-[linear-gradient(to_right,var(--background),transparent)] before:opacity-0 after:w-6 after:bg-[linear-gradient(to_left,var(--background),transparent)] supports-[animation-timeline:scroll()]:before:animate-block-editor-fade-in supports-[animation-timeline:scroll()]:before:[animation-range:0_2rem] supports-[animation-timeline:scroll()]:before:[animation-timeline:--block-editor-bottom-bar] supports-[animation-timeline:scroll()]:after:opacity-0 supports-[animation-timeline:scroll()]:after:animate-block-editor-fade-out supports-[animation-timeline:scroll()]:after:[animation-range:calc(100%-2rem)_100%] supports-[animation-timeline:scroll()]:after:[animation-timeline:--block-editor-bottom-bar] [&_.block-editor-bubble-dropdown]:m-0 [&_.block-editor-bubble-dropdown]:mb-1 [&_.block-editor-bubble-dropdown]:max-h-[50vh] before:pointer-events-none before:absolute before:top-0 before:bottom-0 before:left-0 before:z-1 before:content-[''] after:pointer-events-none after:absolute after:top-0 after:right-0 after:bottom-0 after:z-1 after:content-[''] [@media(hover:none)_and_(pointer:coarse)]:block [&_.block-editor-bubble-dropdown]:top-auto [&_.block-editor-bubble-dropdown]:bottom-full [&_.block-editor-bubble-dropdown]:left-2 [&_.block-editor-bubble-dropdown]:origin-bottom-left [&_.block-editor-bubble-dropdown]:overflow-y-auto"
    >
      <div className="block-editor-bottom-bar-scroll flex h-12 gap-1 [scroll-timeline:--block-editor-bottom-bar_x] [scrollbar-width:none] items-center overflow-x-auto [&::-webkit-scrollbar]:hidden [&>div]:static! [&_.block-editor-bubble-btn]:h-11 [&_.block-editor-bubble-btn]:min-w-11 [&_.block-editor-bubble-btn]:justify-center">
        {items && (
          <>
            {items}
            <Separator />
          </>
        )}
        <Button
          aria-label="Add block"
          onMouseDown={(e) => e.preventDefault()}
          onClick={handleAdd}
        >
          <Plus
          />
        </Button>
        <NodeSelector editor={editor} />
        <Separator />
        <TextButtons editor={editor} />
        <Separator />
        <LinkSelector editor={editor} />
      </div>
    </div>
  );
};
