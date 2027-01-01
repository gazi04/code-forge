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

    // The server ships the two columns already split and shuffled — the
    // pairing itself is never sent to the client, so links can only be
    // confirmed server-side.
    let leftNodes = $state([]);
    let rightNodes = $state([]);
    // Provisional links the student proposes: { leftId: rightId }.
    let bonds = $state({});
    let isCleared = $state(untrack(() => isAlreadyCleared));
    let isVerifying = $state(false);
    let networkFeedback = $state(
        untrack(() => isAlreadyCleared)
            ? '✨ All pairs matched!'
            : 'Pick an item on the left, then its match on the right.',
    );
    let feedbackStatus = $state(
        untrack(() => isAlreadyCleared) ? 'success' : 'info',
    );
    let isCorrect = $derived(isCleared);

    let selectedLeftId = $state(null);

    let totalPairsCount = untrack(() => (data.left_items ?? []).length);
    let movesCount = $state(0);
    let bondedCount = $derived(Object.keys(bonds).length);

    onMount(() => {
        initializeMatrix();
    });

    function isLeftBonded(id) {
        return Object.prototype.hasOwnProperty.call(bonds, id);
    }

    function isRightBonded(id) {
        return Object.values(bonds).includes(id);
    }

    function initializeMatrix() {
        leftNodes = (data.left_items ?? []).map((text, idx) => ({
            id: idx,
            text,
        }));
        rightNodes = (data.right_items ?? []).map((text, idx) => ({
            id: idx,
            text,
        }));

        selectedLeftId = null;
        bonds = {};
        movesCount = 0;
        isCleared = isAlreadyCleared;
        networkFeedback = isAlreadyCleared
            ? '✨ All pairs matched!'
            : 'Pick an item on the left, then its match on the right.';
        feedbackStatus = isAlreadyCleared ? 'success' : 'info';
    }

    function handleLeftClick(id) {
        if (isCleared || isVerifying) {
            return;
        }

        // Clicking an already-linked node breaks the link so it can be redone.
        if (isLeftBonded(id)) {
            const next = { ...bonds };
            delete next[id];
            bonds = next;
            networkFeedback = 'Pair removed. Pick again.';
            feedbackStatus = 'info';

            return;
        }

        if (selectedLeftId === id) {
            selectedLeftId = null;
        } else {
            selectedLeftId = id;
            networkFeedback = 'Now pick its match on the right.';
            feedbackStatus = 'info';
        }
    }

    function handleRightClick(id) {
        if (
            isCleared ||
            isVerifying ||
            isRightBonded(id) ||
            selectedLeftId === null
        ) {
            return;
        }

        movesCount++;
        bonds = { ...bonds, [selectedLeftId]: id };
        selectedLeftId = null;
        playSound('tap');

        if (bondedCount === totalPairsCount) {
            networkFeedback = 'All pairs made! Press "Check pairs".';
        } else {
            networkFeedback = '⚡ Pair made. Keep matching!';
        }

        feedbackStatus = 'info';
    }

    function verifyMatches() {
        if (isCleared || isVerifying || bondedCount !== totalPairsCount) {
            return;
        }

        isVerifying = true;
        networkFeedback = 'Checking your pairs…';
        feedbackStatus = 'info';

        const answer = Object.entries(bonds).map(([leftId, rightId]) => ({
            left: leftNodes.find((n) => n.id === Number(leftId))?.text ?? '',
            right: rightNodes.find((n) => n.id === rightId)?.text ?? '',
        }));

        claimMicroReward(lessonSlug, index, data.block_id, answer, {
            onCorrect: (rewards) => {
                isVerifying = false;
                isCleared = true;
                networkFeedback = `🎉 You did it! All pairs match in ${movesCount} moves.`;
                feedbackStatus = 'success';

                if (rewards.xp > 0) {
                    claimedRewards = rewards;
                }
            },
            onIncorrect: () => {
                isVerifying = false;
                failedAttempts++;
                bonds = {};
                selectedLeftId = null;
                networkFeedback =
                    "Not quite! Some pairs don't match. Try again.";
                feedbackStatus = 'error';
            },
            onFailed: () => {
                isVerifying = false;
                networkFeedback = CLAIM_FAILED_MESSAGE;
                feedbackStatus = 'error';
            },
        });
    }
</script>

<div
    class="w-full bg-[var(--bg-color)] rounded-2xl border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] shadow-2xl mt-8 overflow-hidden font-sans"
>
    <BlockHeader
        icon={data.game_icon || '🔗'}
        title={data.game_title || 'Match It'}
        instructions={data.instructions || 'Match each item with its partner.'}
        isRequired={data.is_required}
        {isCorrect}
        xpReward={data.xp_reward}
        coinReward={data.coin_reward}
    />

    <div class="p-4 sm:p-6 w-full">
        <div class="flex justify-between items-center mb-6 text-xs font-mono">
            <div
                class="px-3 py-1.5 bg-[var(--surface-color)] border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] text-[color-mix(in_srgb,var(--text-color)_60%,transparent)] rounded-md"
            >
                Pairs made: <span class="font-bold text-[var(--text-color)]">
                    {isCleared ? totalPairsCount : bondedCount} / {totalPairsCount}
                </span>
            </div>

            <button
                onclick={initializeMatrix}
                disabled={isCleared}
                class="text-[10px] uppercase tracking-widest font-bold text-[color-mix(in_srgb,var(--text-color)_45%,transparent)] hover:text-[color-mix(in_srgb,var(--text-color)_70%,transparent)] transition-colors disabled:opacity-30"
            >
                ↺ Start over
            </button>
        </div>

        <div
            class="grid grid-cols-1 md:grid-cols-2 gap-5 md:gap-8 relative w-full bg-[color-mix(in_srgb,var(--bg-color)_80%,black)] p-4 sm:p-6 rounded-xl border border-[color-mix(in_srgb,var(--text-color)_8%,transparent)] shadow-inner"
        >
            <div
                class="hidden md:block absolute top-6 bottom-6 left-1/2 -translate-x-1/2 w-px bg-[color-mix(in_srgb,var(--text-color)_5%,transparent)] border-dashed border-l border-[color-mix(in_srgb,var(--text-color)_8%,transparent)]"
            ></div>

            <div class="flex flex-col gap-3">
                <span
                    class="text-[10px] text-[color-mix(in_srgb,var(--text-color)_40%,transparent)] font-mono uppercase tracking-widest font-bold block mb-1 px-1"
                >
                    Items
                </span>
                {#each leftNodes as leftItem (leftItem.id)}
                    {@const isSelected = selectedLeftId === leftItem.id}
                    {@const isAlreadyMatched =
                        isCleared || isLeftBonded(leftItem.id)}

                    <div
                        role="button"
                        tabindex="0"
                        onclick={() => handleLeftClick(leftItem.id)}
                        onkeydown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.preventDefault();
                                handleLeftClick(leftItem.id);
                            }
                        }}
                        class="p-4 rounded-xl font-mono text-xs border text-left transition-all select-none cursor-pointer
              {isAlreadyMatched
                            ? 'bg-emerald-950/20 border-emerald-900/50 text-emerald-400/60 opacity-60'
                            : isSelected
                              ? 'bg-[color-mix(in_srgb,var(--primary-color)_20%,var(--bg-color))] border-[var(--primary-color)] text-[var(--primary-color)] shadow-[0_0_15px_color-mix(in_srgb,var(--primary-color)_30%,transparent)] scale-[1.01]'
                              : 'bg-[color-mix(in_srgb,var(--bg-color)_90%,black)] border-[color-mix(in_srgb,var(--text-color)_5%,transparent)] text-[color-mix(in_srgb,var(--text-color)_80%,transparent)] hover:border-[color-mix(in_srgb,var(--primary-color)_40%,transparent)] hover:bg-[var(--surface-color)]'}"
                    >
                        <div class="flex justify-between items-center">
                            <span class="tracking-wide font-bold">
                                {leftItem.text}
                            </span>
                            {#if isAlreadyMatched}
                                <span
                                    class="text-[10px] text-emerald-500/70 font-bold"
                                >
                                    {isCleared ? '🔒 Paired' : '↺ Undo'}
                                </span>
                            {:else if isSelected}
                                <span
                                    class="w-1.5 h-1.5 rounded-full bg-[var(--primary-color)] animate-ping"
                                ></span>
                            {/if}
                        </div>
                    </div>
                {/each}
            </div>

            <div class="flex flex-col gap-3">
                <span
                    class="text-[10px] text-[color-mix(in_srgb,var(--text-color)_40%,transparent)] font-mono uppercase tracking-widest font-bold block mb-1 px-1"
                >
                    Matches
                </span>
                {#each rightNodes as rightItem (rightItem.id)}
                    {@const isAlreadyMatched =
                        isCleared || isRightBonded(rightItem.id)}
                    {@const isInteractable =
                        selectedLeftId !== null && !isAlreadyMatched}

                    <div
                        role="button"
                        tabindex="0"
                        onclick={() => handleRightClick(rightItem.id)}
                        onkeydown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.preventDefault();
                                handleRightClick(rightItem.id);
                            }
                        }}
                        class="p-4 rounded-xl font-mono text-xs border text-left transition-all select-none
              {isAlreadyMatched
                            ? 'bg-emerald-950/20 border-emerald-900/50 text-emerald-400/60 opacity-50 pointer-events-none'
                            : isInteractable
                              ? 'bg-[color-mix(in_srgb,var(--bg-color)_90%,black)] border-[color-mix(in_srgb,var(--primary-color)_60%,transparent)] text-[var(--text-color)] hover:border-[color-mix(in_srgb,var(--primary-color)_70%,transparent)] hover:bg-[color-mix(in_srgb,var(--primary-color)_10%,var(--bg-color))] cursor-pointer hover:shadow-[0_0_10px_color-mix(in_srgb,var(--primary-color)_15%,transparent)]'
                              : 'bg-[color-mix(in_srgb,var(--bg-color)_90%,black)] border-[color-mix(in_srgb,var(--text-color)_5%,transparent)] text-[color-mix(in_srgb,var(--text-color)_30%,transparent)] opacity-40 cursor-not-allowed'}"
                    >
                        <div class="flex justify-between items-center">
                            <span class="tracking-wide">{rightItem.text}</span>
                            {#if isAlreadyMatched}
                                <span class="text-xs text-emerald-400/80">
                                    ✓ Connected
                                </span>
                            {/if}
                        </div>
                    </div>
                {/each}
            </div>
        </div>

        <div
            class="w-full mt-4 p-3 rounded-lg text-xs font-mono text-center border transition-all duration-300
      {feedbackStatus === 'success'
                ? 'bg-emerald-950/40 text-emerald-400 border-emerald-800/50'
                : ''}
      {feedbackStatus === 'error'
                ? 'bg-rose-950/40 text-rose-400 border-rose-800/50 animate-shake'
                : ''}
      {feedbackStatus === 'info'
                ? 'bg-[color-mix(in_srgb,var(--primary-color)_8%,transparent)] text-[color-mix(in_srgb,var(--text-color)_60%,transparent)] border-[color-mix(in_srgb,var(--primary-color)_20%,transparent)]'
                : ''}"
        >
            {networkFeedback}
        </div>

        <HintBox hint={data.hint} {failedAttempts} isSolved={isCorrect} />

        {#if !isCleared}
            <button
                onclick={verifyMatches}
                disabled={isVerifying || bondedCount !== totalPairsCount}
                class="w-full mt-4 px-8 py-3 rounded-xl font-bold uppercase tracking-wider text-sm transition-transform disabled:opacity-50 disabled:cursor-not-allowed hover:scale-[1.01] active:scale-95 bg-[var(--primary-color)] text-[var(--bg-color)]"
            >
                {isVerifying ? 'Checking…' : 'Check pairs'}
            </button>
        {/if}

        {#if claimedRewards}
            <RewardBadge xp={claimedRewards.xp} coins={claimedRewards.coins} />
        {/if}
    </div>
</div>
