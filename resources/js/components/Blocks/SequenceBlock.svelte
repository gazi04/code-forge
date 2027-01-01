<script>
    import { onMount, untrack } from 'svelte';
    import BlockHeader from '@/components/Blocks/BlockHeader.svelte';
    import HintBox from '@/components/Blocks/HintBox.svelte';
    import RewardBadge from '@/components/Blocks/RewardBadge.svelte';
    import { playSound } from '@/lib/sound';
    import { CLAIM_FAILED_MESSAGE, claimMicroReward } from '@/lib/utils';

    let { data, index, lessonSlug, isAlreadyCleared = false } = $props();
    let claimedRewards = $state(null);
    let failedAttempts = $state(0);

    // The server now ships the items pre-shuffled (the correct order is never
    // sent to the client); we only use them as the starting layout.
    const startingItems = untrack(() =>
        (data.items ?? []).map((item) => item.value),
    );
    let dynamicList = $state([]);
    let isCleared = $state(untrack(() => isAlreadyCleared));
    let isVerifying = $state(false);
    let gameFeedback = $state(
        untrack(() => isAlreadyCleared)
            ? '✨ Everything is in the right order!'
            : 'Click an item to select it...',
    );
    let feedbackStatus = $state(
        untrack(() => isAlreadyCleared) ? 'success' : 'info',
    );
    let isCorrect = $derived(isCleared);

    let selectedIndex = $state(null);
    let attemptsCount = $state(0);

    onMount(() => {
        dynamicList = [...startingItems];
    });

    function selectItem(idx) {
        if (isCleared || isVerifying) {
            return;
        }

        if (selectedIndex === idx) {
            selectedIndex = null; // Toggle off if clicked twice

            return;
        }

        if (selectedIndex === null) {
            selectedIndex = idx;
        } else {
            // Universal execution: Swap ANY two positions clicked by the student
            let temp = dynamicList[selectedIndex];
            dynamicList[selectedIndex] = dynamicList[idx];
            dynamicList[idx] = temp;

            attemptsCount++;
            selectedIndex = null;
            playSound('tap');
        }
    }

    function verifySequence() {
        if (isCleared || isVerifying) {
            return;
        }

        isVerifying = true;
        gameFeedback = 'Checking your order…';
        feedbackStatus = 'info';

        claimMicroReward(lessonSlug, index, data.block_id, [...dynamicList], {
            onCorrect: (rewards) => {
                isVerifying = false;
                isCleared = true;
                gameFeedback = `🎉 You did it! Perfect order in ${attemptsCount} swaps.`;
                feedbackStatus = 'success';

                if (rewards.xp > 0) {
                    claimedRewards = rewards;
                }
            },
            onIncorrect: () => {
                isVerifying = false;
                failedAttempts++;
                gameFeedback =
                    'Not quite! Some items are in the wrong spot. Keep swapping!';
                feedbackStatus = 'info';
            },
            onFailed: () => {
                isVerifying = false;
                gameFeedback = CLAIM_FAILED_MESSAGE;
                feedbackStatus = 'info';
            },
        });
    }

    function resetSequence() {
        dynamicList = [...startingItems];
        selectedIndex = null;
        attemptsCount = 0;
        gameFeedback =
            'Click an item to select it, then click another to swap their positions.';
        feedbackStatus = 'info';
    }
</script>

<div
    class="w-full bg-[var(--bg-color)] rounded-2xl border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] shadow-2xl mt-8 overflow-hidden font-sans"
>
    <BlockHeader
        icon={data.game_icon || '📜'}
        title={data.game_title || 'Put in Order'}
        instructions={data.instructions || 'Put the steps in the right order.'}
        isRequired={data.is_required}
        {isCorrect}
        xpReward={data.xp_reward}
        coinReward={data.coin_reward}
    />

    <div class="p-4 sm:p-6 w-full">
        <div class="flex justify-between items-center mb-4 text-xs font-mono">
            <div
                class="px-3 py-1.5 bg-[var(--surface-color)] border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] text-[color-mix(in_srgb,var(--text-color)_60%,transparent)] rounded-md"
            >
                Swaps Made: <span class="font-bold text-[var(--text-color)]">
                    {attemptsCount}
                </span>
            </div>

            <button
                onclick={resetSequence}
                disabled={isCleared}
                class="text-[10px] uppercase tracking-widest font-bold text-[color-mix(in_srgb,var(--text-color)_45%,transparent)] hover:text-[color-mix(in_srgb,var(--text-color)_70%,transparent)] transition-colors disabled:opacity-30"
            >
                ↺ Start over
            </button>
        </div>

        <div
            class="w-full bg-[color-mix(in_srgb,var(--bg-color)_80%,black)] rounded-xl p-4 border border-[color-mix(in_srgb,var(--text-color)_8%,transparent)] shadow-inner flex flex-col gap-2"
        >
            {#each dynamicList as elementValue, idx (elementValue + '-' + idx)}
                {@const isCurrentSelection = selectedIndex === idx}

                <div
                    role="button"
                    tabindex="0"
                    onclick={() => selectItem(idx)}
                    onkeydown={(e) => {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            selectItem(idx);
                        }
                    }}
                    class="w-full p-3 sm:p-4 rounded-xl border font-mono text-sm transition-all duration-200 flex items-center gap-3 sm:gap-4 select-none cursor-pointer
            {isCleared
                        ? 'bg-emerald-950/30 border-emerald-800/80 text-emerald-300 shadow-[0_0_10px_color-mix(in_srgb,var(--primary-color)_5%,transparent)]'
                        : isCurrentSelection
                          ? 'bg-[color-mix(in_srgb,var(--primary-color)_20%,var(--bg-color))] border-[var(--primary-color)] text-[var(--primary-color)] shadow-[0_0_15px_color-mix(in_srgb,var(--primary-color)_35%,transparent)] scale-[1.01]'
                          : 'bg-[color-mix(in_srgb,var(--bg-color)_90%,black)] border-[color-mix(in_srgb,var(--text-color)_5%,transparent)] text-[color-mix(in_srgb,var(--text-color)_80%,transparent)] hover:border-[color-mix(in_srgb,var(--primary-color)_40%,transparent)] hover:bg-[var(--surface-color)]'}"
                >
                    <div
                        class="w-6 h-6 rounded-md bg-black/40 border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] flex items-center justify-center text-[11px] font-bold text-[color-mix(in_srgb,var(--text-color)_40%,transparent)]"
                    >
                        {idx + 1}
                    </div>

                    <div
                        class="flex-1 min-w-0 whitespace-pre-wrap break-words tracking-wide"
                    >
                        {elementValue}
                    </div>

                    <div
                        class="w-2 h-2 rounded-full transition-all duration-300
            {isCleared
                            ? 'bg-emerald-500 shadow-[0_0_8px_#10b981]'
                            : isCurrentSelection
                              ? 'bg-[var(--primary-color)] shadow-[0_0_8px_var(--primary-color)]'
                              : 'bg-[color-mix(in_srgb,var(--text-color)_5%,transparent)]'}"
                    ></div>
                </div>
            {/each}
        </div>

        <div
            class="w-full mt-4 p-3 rounded-lg text-xs font-mono text-center border transition-all
      {feedbackStatus === 'success'
                ? 'bg-emerald-950/40 text-emerald-400 border-emerald-800/50'
                : 'bg-[color-mix(in_srgb,var(--primary-color)_8%,transparent)] text-[color-mix(in_srgb,var(--text-color)_60%,transparent)] border-[color-mix(in_srgb,var(--primary-color)_20%,transparent)]'}"
        >
            {gameFeedback}
        </div>

        <HintBox hint={data.hint} {failedAttempts} isSolved={isCorrect} />

        {#if !isCleared}
            <button
                onclick={verifySequence}
                disabled={isVerifying || dynamicList.length === 0}
                class="w-full mt-4 px-8 py-3 rounded-xl font-bold uppercase tracking-wider text-sm transition-transform disabled:opacity-50 disabled:cursor-not-allowed hover:scale-[1.01] active:scale-95 bg-[var(--primary-color)] text-[var(--bg-color)]"
            >
                {isVerifying ? 'Verifying…' : 'Check order'}
            </button>
        {/if}

        {#if claimedRewards}
            <RewardBadge xp={claimedRewards.xp} coins={claimedRewards.coins} />
        {/if}
    </div>
</div>
