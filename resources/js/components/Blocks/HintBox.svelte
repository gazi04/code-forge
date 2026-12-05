<script>
    import { playSound } from '@/lib/sound';

    /**
     * Optional author-written hint for a block. Offered (never forced) once
     * the student has failed the block a few times, then kept open.
     */
    let {
        hint = '',
        failedAttempts = 0,
        isSolved = false,
        class: className = 'mt-4',
    } = $props();

    const HINT_AFTER_FAILED_ATTEMPTS = 2;

    let isRevealed = $state(false);

    let isAvailable = $derived(
        typeof hint === 'string' &&
            hint.trim() !== '' &&
            !isSolved &&
            failedAttempts >= HINT_AFTER_FAILED_ATTEMPTS,
    );

    function revealHint() {
        isRevealed = true;
        playSound('tap');
    }
</script>

{#if isAvailable}
    <div class="w-full {className}">
        {#if isRevealed}
            <div
                class="p-3 sm:p-4 rounded-xl border border-[color-mix(in_srgb,var(--accent-color)_40%,transparent)] bg-[color-mix(in_srgb,var(--accent-color)_10%,transparent)] text-sm text-[var(--text-color)] leading-relaxed whitespace-pre-wrap break-words animate-fade-in"
                role="status"
            >
                <span class="font-bold text-[var(--accent-color)]">
                    💡 Hint:
                </span>
                {hint.trim()}
            </div>
        {:else}
            <button
                type="button"
                onclick={revealHint}
                class="px-4 py-2.5 sm:py-2 rounded-xl text-sm font-bold border border-[color-mix(in_srgb,var(--accent-color)_40%,transparent)] bg-[color-mix(in_srgb,var(--accent-color)_10%,transparent)] text-[var(--accent-color)] transition-transform hover:scale-105 active:scale-95 animate-bounce-in"
            >
                💡 Need a hint?
            </button>
        {/if}
    </div>
{/if}
