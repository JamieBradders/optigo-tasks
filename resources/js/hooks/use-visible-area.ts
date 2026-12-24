import { useEffect } from 'react';

/** A viewport reported as larger than this is zoomed in. Browsers round, so an unzoomed one is not always exactly 1. */
const ZOOMED_IN = 1.01;

/** The least a phone's on-screen keyboard covers, in pixels. The browser's own bars, which come and go while scrolling, cover less. */
const SMALLEST_KEYBOARD = 150;

/** How long an iPhone's keyboard takes to slide in or out, in milliseconds. */
const KEYBOARD_SLIDE = 300;

/** How long to wait for a keyboard that should be closing to have closed, in milliseconds, before believing that it is still open. */
const KEYBOARD_CLOSED_BY = 1000;

/** The part of the screen that can be seen, and whether the on-screen keyboard is what hides the rest. */
type VisibleArea = { top: number; height: number; isKeyboardOpen: boolean };

/**
 * Publish the part of the screen above a phone's on-screen keyboard as the CSS variables `--visible-top` and `--visible-height`. No CSS
 * unit shrinks when the keyboard opens, so anything meant to fill the screen would otherwise end up partly behind it.
 *
 * To style what should make room for typing, the page also has a `data-keyboard-open` attribute while the keyboard is open or opening. The
 * visible area moves along with the keyboard, and the page has a `data-keyboard-moving` attribute meanwhile.
 */
export function useVisibleArea(): void {
    useEffect(() => {
        const viewport = window.visualViewport;
        const root = document.documentElement;

        if (!viewport) {
            return;
        }

        const measure = (): VisibleArea => {
            // Zooming in also shrinks the viewport, and moves it about the page. Neither should resize or move anything.
            const height = viewport.height * viewport.scale;

            return {
                top: viewport.scale > ZOOMED_IN ? 0 : viewport.offsetTop,
                height,
                isKeyboardOpen: root.clientHeight - height >= SMALLEST_KEYBOARD,
            };
        };

        // The page cannot be scrolled by hand while a dialog is open, so this is where it belongs throughout.
        const pageScroll = window.scrollY;
        let undoneTop: number | undefined;
        let skipsMove = false;
        let shown = measure();
        let target = shown;
        let heightWithoutKeyboard = shown.isKeyboardOpen
            ? root.clientHeight
            : shown.height;
        let frame = 0;
        let closingTimer: number | undefined;

        const show = (area: VisibleArea): void => {
            shown = area;
            root.style.setProperty('--visible-top', `${area.top}px`);
            root.style.setProperty('--visible-height', `${area.height}px`);
        };

        const moveTo = (area: VisibleArea): void => {
            const from = shown;
            const isKeyboardMoving =
                area.isKeyboardOpen !== target.isKeyboardOpen;

            // The browser reports the same area many times over, which must not cut a move short.
            if (
                !skipsMove &&
                !isKeyboardMoving &&
                area.top === target.top &&
                area.height === target.height
            ) {
                return;
            }

            const isShrinking = area.height < from.height;

            target = area;
            cancelAnimationFrame(frame);
            root.toggleAttribute('data-keyboard-open', area.isKeyboardOpen);

            const finish = (): void => {
                skipsMove = false;
                root.removeAttribute('data-keyboard-moving');
                show(area);

                if (isShrinking) {
                    scrollFocusIntoView();
                }
            };

            if (
                skipsMove ||
                !isKeyboardMoving ||
                window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ) {
                finish();

                return;
            }

            root.setAttribute('data-keyboard-moving', '');

            const start = performance.now();
            const step = (now: number): void => {
                const elapsed = Math.max(0, now - start) / KEYBOARD_SLIDE;

                if (elapsed >= 1) {
                    finish();

                    return;
                }

                const progress = 1 - (1 - elapsed) ** 3;
                const between = (a: number, b: number): number =>
                    a + (b - a) * progress;

                show({
                    top: between(from.top, area.top),
                    height: between(from.height, area.height),
                    isKeyboardOpen: area.isKeyboardOpen,
                });

                if (isShrinking) {
                    scrollFocusIntoView();
                }

                frame = requestAnimationFrame(step);
            };

            frame = requestAnimationFrame(step);
        };

        const stopClosing = (): void => {
            window.clearTimeout(closingTimer);
            closingTimer = undefined;
        };

        // To show a low field above the keyboard, Safari scrolls the page, and the dialog with it. The dialog makes room for the field itself,
        // so that is undone. Left alone, Safari undoes it as the keyboard closes, which moves a button away from the finger tapping it.
        const undoPageScroll = (area: VisibleArea): VisibleArea => {
            if (area.isKeyboardOpen && window.scrollY !== pageScroll) {
                undoneTop = viewport.offsetTop;
                window.scrollTo({ top: pageScroll, behavior: 'instant' });
                // Safari had already lifted the field above the keyboard, so the room for it is needed at once.
                skipsMove = true;
            }

            // Safari goes on reporting the old position for a while.
            if (viewport.offsetTop !== undoneTop) {
                undoneTop = undefined;
            }

            return undoneTop === undefined ? area : { ...area, top: 0 };
        };

        const update = (): void => {
            const area = undoPageScroll(measure());

            if (!area.isKeyboardOpen) {
                heightWithoutKeyboard = area.height;
                stopClosing();
            }

            // Until a closing keyboard has gone, the browser goes on reporting the area above it.
            if (closingTimer === undefined) {
                moveTo(area);
            }
        };

        // An iPhone only reports that the keyboard has closed once it has finished sliding away. It starts to when typing ends, so that is
        // when to move. Any scrolling it did to make room is undone there and then, rather than along with the keyboard.
        const closeWithKeyboard = (event: FocusEvent): void => {
            if (
                !target.isKeyboardOpen ||
                closingTimer !== undefined ||
                (event.relatedTarget instanceof Element &&
                    isTypingIn(event.relatedTarget))
            ) {
                return;
            }

            closingTimer = window.setTimeout(() => {
                stopClosing();
                update();
            }, KEYBOARD_CLOSED_BY);
            show({ ...shown, top: 0 });
            moveTo({
                top: 0,
                height: heightWithoutKeyboard,
                isKeyboardOpen: false,
            });
        };

        const reopenWithKeyboard = (event: FocusEvent): void => {
            if (
                closingTimer !== undefined &&
                event.target instanceof Element &&
                isTypingIn(event.target)
            ) {
                stopClosing();
                update();
            }
        };

        show(shown);
        root.toggleAttribute('data-keyboard-open', shown.isKeyboardOpen);
        viewport.addEventListener('resize', update);
        viewport.addEventListener('scroll', update);
        document.addEventListener('focusout', closeWithKeyboard);
        document.addEventListener('focusin', reopenWithKeyboard);

        return () => {
            cancelAnimationFrame(frame);
            stopClosing();
            viewport.removeEventListener('resize', update);
            viewport.removeEventListener('scroll', update);
            document.removeEventListener('focusout', closeWithKeyboard);
            document.removeEventListener('focusin', reopenWithKeyboard);

            for (const name of ['--visible-top', '--visible-height']) {
                root.style.removeProperty(name);
            }

            root.removeAttribute('data-keyboard-open');
            root.removeAttribute('data-keyboard-moving');
        };
    }, []);
}

/** Whether an element is one that the on-screen keyboard types in. */
function isTypingIn(element: Element | null): boolean {
    return (
        element instanceof HTMLElement &&
        (element.isContentEditable || element.matches('input, textarea'))
    );
}

/** Scroll to what is being typed in: the field, or in an editor, which can be taller than the screen, the block that holds the caret. */
function scrollFocusIntoView(): void {
    const focused = document.activeElement;

    if (!(focused instanceof HTMLElement) || focused === document.body) {
        return;
    }

    const caret = window.getSelection()?.focusNode;
    const target =
        focused.isContentEditable && caret && focused.contains(caret)
            ? caret instanceof Element
                ? caret
                : caret.parentElement
            : focused;

    target?.scrollIntoView({ block: 'nearest' });
}
