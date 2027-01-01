<script>
    import { untrack } from 'svelte';
    import BlockHeader from '@/components/Blocks/BlockHeader.svelte';
    import HintBox from '@/components/Blocks/HintBox.svelte';
    import RewardBadge from '@/components/Blocks/RewardBadge.svelte';
    import { playSound } from '@/lib/sound';
    import { CLAIM_FAILED_MESSAGE, claimMicroReward } from '@/lib/utils';

    let { data, index, lessonSlug, isAlreadyCleared = false } = $props();
    let claimedRewards = $state(null);
    let failedAttempts = $state(0);

    let selectedIndexes = $state([]);
    let isSubmitted = $state(untrack(() => isAlreadyCleared));
    let isCorrect = $state(untrack(() => isAlreadyCleared));
    let isVerifying = $state(false);
    let feedbackMessages = $state(
        untrack(() => isAlreadyCleared)
            ? [{ type: 'success', text: 'You already solved this one!' }]
            : [],
    );

    let isMultiple = $derived(data.question_type === 'multiple');

    function toggleSelection(ansIndex) {
        // Prevent changing answers after a correct submission
        if (isCorrect || isVerifying) {
            return;
        }

        isSubmitted = false;
        feedbackMessages = [];
        playSound('tap');

        if (isMultiple) {
            if (selectedIndexes.includes(ansIndex)) {
                selectedIndexes = selectedIndexes.filter((i) => i !== ansIndex);
            } else {
                selectedIndexes = [...selectedIndexes, ansIndex];
            }
        } else {
            selectedIndexes = [ansIndex];
        }
    }

    function toInfoMessages(feedback) {
        return feedback.map((text) => ({ text, type: 'info' }));
    }

    function submitQuiz() {
        if (selectedIndexes.length === 0 || isVerifying) {
            return;
        }

        isVerifying = true;
        isSubmitted = true;
        feedbackMessages = [];

        // The server is the sole authority on correctness — it validates the
        // selected indexes against the block's answer keys (which are never
        // shipped to the client) before granting any reward.
        claimMicroReward(lessonSlug, index, data.block_id, selectedIndexes, {
            onCorrect: (rewards, feedback) => {
                isVerifying = false;
                isCorrect = true;

                if (rewards.xp > 0) {
                    claimedRewards = rewards;
                }

                feedbackMessages = [
                    { text: 'Correct! Nice work.', type: 'success' },
                    ...toInfoMessages(feedback),
                ];
            },
            onIncorrect: (feedback) => {
                isVerifying = false;
                isCorrect = false;
                failedAttempts++;
                feedbackMessages = [
                    { text: 'Not quite! Try again.', type: 'error' },
                    ...toInfoMessages(feedback),
                ];
            },
            onFailed: () => {
                isVerifying = false;
                feedbackMessages = [
                    { text: CLAIM_FAILED_MESSAGE, type: 'error' },
                ];
            },
        });
    }
</script>

<div
    class="w-full bg-[var(--bg-color)] rounded-2xl border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] shadow-2xl mt-8 overflow-hidden font-sans"
>
    <BlockHeader
        icon={data.game_icon || '❓'}
        title={data.game_title || 'Quiz Time'}
        instructions={data.instructions || 'Pick the right answer.'}
        isRequired={data.is_required}
        {isCorrect}
        xpReward={data.xp_reward}
        coinReward={data.coin_reward}
    />

    <!-- Question Body -->
    <div class="p-4 sm:p-6">
        <h3
            class="text-lg font-medium text-[var(--text-color)] mb-6 leading-relaxed"
        >
            {data.question}
        </h3>

        <div class="space-y-3">
            {#each data.answers as answer, i (i)}
                {@const isSelected = selectedIndexes.includes(i)}

                <!-- svelte-ignore a11y_click_events_have_key_events -->
                <!-- svelte-ignore a11y_no_static_element_interactions -->
                <div
                    class="p-3 sm:p-4 rounded-xl border transition-all cursor-pointer flex items-start gap-3 sm:gap-4
            {isSelected
                        ? 'border-[var(--primary-color)] bg-[color-mix(in_srgb,var(--primary-color)_10%,transparent)]'
                        : 'border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] hover:border-[color-mix(in_srgb,var(--text-color)_30%,transparent)] active:border-[color-mix(in_srgb,var(--text-color)_30%,transparent)] active:bg-[color-mix(in_srgb,var(--primary-color)_5%,transparent)]'}
            {isCorrect ? 'opacity-60 cursor-not-allowed' : ''}"
                    onclick={() => toggleSelection(i)}
                >
                    <!-- Custom Checkbox/Radio UI -->
                    <div
                        class="mt-1 w-5 h-5 flex-shrink-0 border flex items-center justify-center
            {isMultiple ? 'rounded' : 'rounded-full'}
            {isSelected
                            ? 'border-[var(--primary-color)] bg-[var(--primary-color)] text-[var(--bg-color)]'
                            : 'border-[color-mix(in_srgb,var(--text-color)_30%,transparent)]'}"
                    >
                        {#if isSelected}
                            <span class="text-xs font-black">✓</span>
                        {/if}
                    </div>
                    <span
                        class="text-[var(--text-color)] opacity-90 min-w-0 break-words"
                    >
                        {answer.text}
                    </span>
                </div>
            {/each}
        </div>

        <!-- Action & Feedback Footer -->
        <div class="mt-8 flex flex-col sm:flex-row items-center gap-4">
            <button
                onclick={submitQuiz}
                disabled={selectedIndexes.length === 0 ||
                    isCorrect ||
                    isVerifying}
                class="w-full sm:w-auto px-8 py-3 rounded-xl font-bold uppercase tracking-wider text-sm transition-transform disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100 hover:scale-105 active:scale-95
          {isCorrect
                    ? 'bg-green-500/20 text-green-400 border border-green-500/30'
                    : 'bg-[var(--primary-color)] text-[var(--bg-color)]'}"
            >
                {isCorrect
                    ? 'Solved!'
                    : isVerifying
                      ? 'Verifying…'
                      : 'Check answer'}
            </button>

            <div class="flex flex-col gap-1" aria-live="polite">
                {#if isSubmitted}
                    {#each feedbackMessages as msg, i (i)}
                        <span
                            class="text-sm font-medium {msg.type === 'success'
                                ? 'text-green-400'
                                : msg.type === 'error'
                                  ? 'text-red-400'
                                  : 'text-[var(--text-color)] opacity-90'} animate-fade-in"
                        >
                            {msg.type === 'success'
                                ? '✨'
                                : msg.type === 'error'
                                  ? '❌'
                                  : '💡'}
                            {msg.text}
                        </span>
                    {/each}
                {/if}
            </div>

            {#if claimedRewards}
                <RewardBadge
                    xp={claimedRewards.xp}
                    coins={claimedRewards.coins}
                />
            {/if}
        </div>

        <HintBox hint={data.hint} {failedAttempts} isSolved={isCorrect} />
    </div>
</div>
