/**
 * One place to ask "should we animate?". Motion is reduced when the student
 * turned on Accessibility Mode (Profile → System Settings) or when their
 * device asks for reduced motion. Safe to call during SSR.
 */

let isAccessibilityModeEnabled = false;

/** Apply the student's Accessibility Mode preference to the whole page. */
export function setAccessibilityMode(isEnabled: boolean): void {
    isAccessibilityModeEnabled = isEnabled;

    if (typeof document !== 'undefined') {
        document.documentElement.classList.toggle(
            'accessibility-mode',
            isEnabled,
        );
    }
}

export function prefersReducedMotion(): boolean {
    if (isAccessibilityModeEnabled) {
        return true;
    }

    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}
