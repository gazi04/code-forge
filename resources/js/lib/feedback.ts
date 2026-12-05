import confetti from 'canvas-confetti';
import { prefersReducedMotion } from '@/lib/motion';
import { playSound } from '@/lib/sound';

/**
 * `correct`: first successful claim; `already`: block was cleared before;
 * `wrong`: the answer was rejected.
 */
export type BlockFeedbackKind = 'correct' | 'already' | 'wrong';

/** Resolve a theme CSS variable to its real value (Web Animations can't use var()). */
function themeColor(element: Element, name: string, fallback: string): string {
    const value = getComputedStyle(element).getPropertyValue(name).trim();

    return value === '' ? fallback : value;
}

function shake(element: HTMLElement): void {
    element.animate(
        [
            { transform: 'translateX(0)' },
            { transform: 'translateX(-6px)' },
            { transform: 'translateX(6px)' },
            { transform: 'translateX(-4px)' },
            { transform: 'translateX(4px)' },
            { transform: 'translateX(0)' },
        ],
        { duration: 400, easing: 'ease-in-out' },
    );
}

function pop(element: HTMLElement): void {
    const primary = themeColor(element, '--primary-color', 'currentColor');

    element.animate(
        [
            { transform: 'scale(1)', boxShadow: '0 0 0 0 transparent' },
            {
                transform: 'scale(1.02)',
                boxShadow: `0 0 32px 4px color-mix(in srgb, ${primary} 45%, transparent)`,
            },
            { transform: 'scale(1)', boxShadow: '0 0 0 0 transparent' },
        ],
        { duration: 600, easing: 'cubic-bezier(0.34, 1.56, 0.64, 1)' },
    );
}

function burst(element: HTMLElement): void {
    const rect = element.getBoundingClientRect();
    const colors = ['--primary-color', '--accent-color', '--text-color']
        .map((name) => themeColor(element, name, ''))
        .filter((color) => color !== '');

    void confetti({
        particleCount: 40,
        spread: 70,
        startVelocity: 30,
        ticks: 120,
        scalar: 0.8,
        origin: {
            x: (rect.left + rect.width / 2) / window.innerWidth,
            y: Math.max(rect.top, 0) / window.innerHeight,
        },
        colors: colors.length > 0 ? colors : undefined,
        disableForReducedMotion: true,
    });
}

/**
 * React to a block result with sound and motion in one place, so every block
 * type feels the same. Motion is skipped when the student prefers reduced
 * motion; nothing here may ever break the lesson.
 */
export function blockFeedback(
    blockIndex: number,
    kind: BlockFeedbackKind,
): void {
    playSound(kind === 'wrong' ? 'wrong' : 'correct');

    try {
        if (typeof window === 'undefined' || prefersReducedMotion()) {
            return;
        }

        const element = document.querySelector<HTMLElement>(
            `[data-block-index="${blockIndex}"]`,
        );

        if (!element) {
            return;
        }

        if (kind === 'wrong') {
            shake(element);

            return;
        }

        pop(element);

        if (kind === 'correct') {
            burst(element);
        }
    } catch {
        // Motion is a nice-to-have; it must never break the lesson.
    }
}

/**
 * Point the student at a block they still need to finish: a soft tap sound
 * and a gentle pop once the page has scrolled to it.
 */
export function nudgeBlock(blockIndex: number): void {
    playSound('tap');

    try {
        if (typeof window === 'undefined' || prefersReducedMotion()) {
            return;
        }

        const element = document.querySelector<HTMLElement>(
            `[data-block-index="${blockIndex}"]`,
        );

        if (element) {
            setTimeout(() => pop(element), 400);
        }
    } catch {
        // Motion is a nice-to-have; it must never break the lesson.
    }
}
