<script>
    import { onMount } from 'svelte';
    import { prefersReducedMotion } from '@/lib/motion';

    /** Rewards actually granted by the server for this block. */
    let { xp = 0, coins = 0 } = $props();

    const DURATION_MS = 600;

    let shownXp = $state(0);
    let shownCoins = $state(0);

    let label = $derived(`+${xp} XP and +${coins} coins earned`);

    onMount(() => {
        if (prefersReducedMotion()) {
            shownXp = xp;
            shownCoins = coins;

            return;
        }

        let frame;
        const start = performance.now();

        const tick = (now) => {
            const progress = Math.min((now - start) / DURATION_MS, 1);
            const eased = 1 - Math.pow(1 - progress, 3);

            shownXp = Math.round(xp * eased);
            shownCoins = Math.round(coins * eased);

            if (progress < 1) {
                frame = requestAnimationFrame(tick);
            }
        };

        frame = requestAnimationFrame(tick);

        return () => cancelAnimationFrame(frame);
    });
</script>

{#if xp > 0 || coins > 0}
    <div
        class="mt-3 inline-flex items-center gap-2 px-3 py-1.5 bg-amber-500/10 border border-amber-500/30 rounded-lg text-xs font-bold text-amber-400 animate-bounce-in tabular-nums"
        role="status"
        aria-label={label}
    >
        <span aria-hidden="true">
            ✨ +{shownXp} XP & +{shownCoins} coins earned!
        </span>
    </div>
{/if}
