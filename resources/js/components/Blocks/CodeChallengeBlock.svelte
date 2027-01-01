<script>
    import { onMount, untrack } from 'svelte';
    import BlockHeader from '@/components/Blocks/BlockHeader.svelte';
    import HintBox from '@/components/Blocks/HintBox.svelte';
    import RewardBadge from '@/components/Blocks/RewardBadge.svelte';
    import { blockFeedback } from '@/lib/feedback';
    import { CLAIM_FAILED_MESSAGE, claimMicroReward } from '@/lib/utils';

    let { data, index, lessonSlug, isAlreadyCleared = false } = $props();
    let claimedRewards = $state(null);
    let failedAttempts = $state(0);

    let userCode = $state(untrack(() => data.initial_code) || '');
    let terminalOutput = $state(
        untrack(() => isAlreadyCleared)
            ? '> All tests passed. Great work!\n'
            : '',
    );
    let isExecuting = $state(false);
    let testResults = $state(
        untrack(
            () =>
                data.test_cases?.map((tc) => ({
                    ...tc,
                    passed: isAlreadyCleared ? true : null,
                })) || [],
        ),
    );
    let isCorrect = $derived(
        isAlreadyCleared ||
            (testResults.length > 0 &&
                testResults.every((t) => t.passed === true)),
    );

    let pyodideReady = $state(false);
    let pyodideInstance = null;

    onMount(async () => {
        if (data.language === 'python') {
            const script = document.createElement('script');
            script.src =
                'https://cdn.jsdelivr.net/pyodide/v0.25.0/full/pyodide.js';
            script.onload = async () => {
                pyodideInstance = await window.loadPyodide();
                pyodideReady = true;
            };
            document.head.appendChild(script);
        } else {
            pyodideReady = true;
        }
    });

    async function runCode() {
        isExecuting = true;
        terminalOutput = '> Running your code...\n\n';

        if (data.language === 'python') {
            let allTestsPassed = true;

            for (let i = 0; i < testResults.length; i++) {
                const test = testResults[i];
                const label = test.is_hidden ? 'Secret test' : test.name;

                try {
                    pyodideInstance.runPython(`
            import sys
            import io
            sys.stdout = io.StringIO()
          `);

                    const scriptToRun = `${userCode}\n\n${test.setup_code || ''}`;

                    await pyodideInstance.runPythonAsync(scriptToRun);

                    let actualOutput = pyodideInstance
                        .runPython('sys.stdout.getvalue()')
                        .trim();

                    const expected = test.expected_output.trim();
                    const passed = actualOutput === expected;

                    testResults[i].passed = passed;

                    if (passed) {
                        terminalOutput += `✅ [${label}]: Passed! (You printed: "${actualOutput}")\n`;
                    } else {
                        allTestsPassed = false;
                        // A secret test must not print the answer it checks for.
                        terminalOutput += test.is_hidden
                            ? `❌ [${label}]: Failed. Does your code work for other values too?\n`
                            : `❌ [${label}]: Failed.\n   Expected: "${expected}"\n   Got: "${actualOutput}"\n`;
                    }
                } catch (err) {
                    allTestsPassed = false;
                    testResults[i].passed = false;
                    terminalOutput += `💥 [${label}] Your code hit an error: ${err.message}\n`;
                }
            }

            if (allTestsPassed && testResults.length > 0) {
                terminalOutput += '\n✨ QUEST COMPLETE! All tests passed. ✨';
                claimMicroReward(lessonSlug, index, data.block_id, null, {
                    onCorrect: (rewards) => {
                        claimedRewards = rewards;
                    },
                    onFailed: () => {
                        testResults.forEach((test) => {
                            test.passed = null;
                        });
                        terminalOutput = `> ${CLAIM_FAILED_MESSAGE}`;
                    },
                });
            } else {
                terminalOutput +=
                    "\n❌ Not quite! Some tests didn't pass. Change your code and try again.";
                failedAttempts++;
                blockFeedback(index, 'wrong');
            }
        }

        isExecuting = false;
    }
</script>

<div
    class="w-full bg-[var(--bg-color)] rounded-2xl border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] shadow-2xl mt-8 overflow-hidden font-sans"
>
    <BlockHeader
        icon={data.game_icon || '🖥️'}
        title={data.game_title || `Code Challenge (${data.language})`}
        instructions={data.instructions || 'Write your code here.'}
        isRequired={data.is_required}
        {isCorrect}
        xpReward={data.xp_reward}
        coinReward={data.coin_reward}
    />

    {#if data.description}
        <div
            class="px-6 py-4 bg-[color-mix(in_srgb,var(--bg-color)_80%,black)] border-b border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] text-sm text-[color-mix(in_srgb,var(--text-color)_60%,transparent)] leading-relaxed whitespace-pre-wrap"
        >
            {data.description}
        </div>
    {/if}

    <div class="grid grid-cols-1 lg:grid-cols-2">
        <div
            class="relative border-r border-[color-mix(in_srgb,var(--text-color)_5%,transparent)]"
        >
            <textarea
                bind:value={userCode}
                class="w-full h-40 sm:h-72 lg:h-[400px] bg-transparent p-4 sm:p-6 font-mono text-base sm:text-sm text-[var(--text-color)] focus:outline-none resize-none"
                spellcheck="false"></textarea>

            <div class="absolute bottom-4 right-4">
                <button
                    onclick={runCode}
                    disabled={!pyodideReady || isExecuting}
                    class="px-6 py-2 rounded-lg bg-[var(--primary-color)] text-[var(--bg-color)] font-bold uppercase tracking-wider text-xs hover:scale-105 active:scale-95 transition-transform disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                >
                    {#if isExecuting}
                        Running...
                    {:else}
                        ▶ Run code
                    {/if}
                </button>
            </div>
        </div>

        <div class="flex flex-col h-40 sm:h-72 lg:h-[400px]">
            <div
                class="flex-1 p-4 sm:p-6 bg-[color-mix(in_srgb,var(--bg-color)_70%,black)] overflow-y-auto"
            >
                <div
                    class="font-mono text-xs text-[color-mix(in_srgb,var(--text-color)_40%,transparent)] uppercase tracking-widest mb-2"
                >
                    Output
                </div>
                <pre
                    class="font-mono text-sm text-green-400 whitespace-pre-wrap">{terminalOutput}</pre>
            </div>

            {#if testResults.length > 0}
                <div
                    class="h-1/2 p-4 sm:p-6 bg-[color-mix(in_srgb,var(--bg-color)_30%,transparent)] border-t border-[color-mix(in_srgb,var(--text-color)_5%,transparent)] overflow-y-auto"
                >
                    <div
                        class="font-mono text-xs text-[color-mix(in_srgb,var(--text-color)_40%,transparent)] uppercase tracking-widest mb-4"
                    >
                        Quest goals
                    </div>

                    <div class="space-y-3">
                        {#each testResults as test, i (i)}
                            {#if !test.is_hidden}
                                <div class="flex items-center gap-3 text-sm">
                                    {#if test.passed === null}
                                        <div
                                            class="w-5 h-5 rounded-full border-2 border-[color-mix(in_srgb,var(--text-color)_20%,transparent)]"
                                        ></div>
                                    {:else if test.passed}
                                        <div
                                            class="w-5 h-5 rounded-full bg-[var(--accent-color)] flex items-center justify-center text-[var(--bg-color)] text-xs"
                                        >
                                            ✓
                                        </div>
                                    {:else}
                                        <div
                                            class="w-5 h-5 rounded-full bg-red-500 flex items-center justify-center text-white text-xs"
                                        >
                                            ✕
                                        </div>
                                    {/if}
                                    <span
                                        class="font-mono opacity-80"
                                        class:opacity-40={test.passed === null}
                                    >
                                        {test.name}
                                    </span>
                                </div>
                            {/if}
                        {/each}
                    </div>
                </div>
            {/if}
        </div>
    </div>

    <HintBox
        hint={data.hint}
        {failedAttempts}
        isSolved={isCorrect}
        class="px-4 pt-4 pb-4 sm:px-6"
    />

    {#if claimedRewards}
        <div class="px-4 pb-4 sm:px-6">
            <RewardBadge xp={claimedRewards.xp} coins={claimedRewards.coins} />
        </div>
    {/if}
</div>
