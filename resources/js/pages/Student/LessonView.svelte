<script>
    import { Link, useForm, router } from '@inertiajs/svelte';
    import { onMount, tick } from 'svelte';
    import BugHuntBlock from '../../components/Blocks/BugHuntBlock.svelte';
    import CodeChallengeBlock from '../../components/Blocks/CodeChallengeBlock.svelte';
    import LabyrinthBlock from '../../components/Blocks/LabyrinthBlock.svelte';
    import QuizBlock from '../../components/Blocks/QuizBlock.svelte';
    import SequenceBlock from '../../components/Blocks/SequenceBlock.svelte';
    import TextBlock from '../../components/Blocks/TextBlock.svelte';
    import VariableMatchingBlock from '../../components/Blocks/VariableMatchingBlock.svelte';
    import LessonHeader from '../../components/LessonHeader.svelte';
    import Layout from '../../layouts/StudentLayout.svelte';
    import { nudgeBlock } from '@/lib/feedback';
    import { prefersReducedMotion } from '@/lib/motion';
    import { playSound } from '@/lib/sound';

    let {
        lesson,
        theme,
        course_slug,
        previous_lesson_slug = null,
        next_lesson_slug = null,
        cleared_block_indices = [],
        is_completed = false,
    } = $props();

    let actualLesson = $derived(lesson?.data ?? lesson);
    let blocks = $derived(actualLesson?.blocks || []);

    let blockRefs = $state([]);

    // Required blocks the student still has to clear before moving on. Props
    // reload after every block claim, so this shrinks as they solve them.
    let missingRequiredIndices = $derived(
        is_completed
            ? []
            : blocks.flatMap((block, i) =>
                  (block.data?.is_required ?? false) &&
                  !cleared_block_indices.includes(i)
                      ? [i]
                      : [],
              ),
    );
    let firstIncompleteIndex = $derived(missingRequiredIndices[0] ?? -1);
    let isAdvanceLocked = $derived(missingRequiredIndices.length > 0);
    let lockedMessage = $derived(
        missingRequiredIndices.length === 1
            ? 'Finish 1 more required challenge to go on'
            : `Finish ${missingRequiredIndices.length} more required challenges to go on`,
    );

    const blockRegistry = {
        text_content: TextBlock,
        code_challenge: CodeChallengeBlock,
        quiz: QuizBlock,
        labyrinth_challenge: LabyrinthBlock,
        sequence_challenge: SequenceBlock,
        bughunt_challenge: BugHuntBlock,
        variable_matching_challenge: VariableMatchingBlock,
    };

    const claimForm = useForm({});

    let errorMessage = $state('');

    // The sticky header's height changes with screen size and title length.
    function stickyHeaderBottom() {
        const header = document.querySelector('[data-lesson-header]');

        return header
            ? parseFloat(getComputedStyle(header).top) + header.offsetHeight
            : 0;
    }

    function scrollToBlock(index) {
        const el = blockRefs[index];

        if (!el) {
            return;
        }

        const gap = 24;
        const top =
            el.getBoundingClientRect().top +
            window.scrollY -
            stickyHeaderBottom() -
            gap;
        window.scrollTo({
            top,
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        });
    }

    onMount(async () => {
        if (firstIncompleteIndex > 0) {
            await tick();
            scrollToBlock(firstIncompleteIndex);
        }
    });

    function handleAdvanceOrFinish() {
        errorMessage = '';

        // Show the student what's left instead of a round trip that the
        // server would reject anyway (it still enforces the gate).
        if (isAdvanceLocked) {
            scrollToBlock(firstIncompleteIndex);
            nudgeBlock(firstIncompleteIndex);

            return;
        }

        claimForm.post(`/lessons/${actualLesson.slug}/submit`, {
            preserveScroll: true,
            onError: (errors) => {
                if (errors.error) {
                    errorMessage = errors.error;
                    setTimeout(() => {
                        errorMessage = '';
                    }, 5000);
                }
            },
            onSuccess: (page) => {
                const navigateForward = () => {
                    if (next_lesson_slug) {
                        router.visit(`/lessons/${next_lesson_slug}`);
                    } else {
                        router.visit(`/course/${course_slug}`);
                    }
                };

                const hasLevelUp = page.props.flash?.game_result?.leveled_up;
                const hasWorldCompletion = !!page.props.flash?.world_completed;

                // Level-up / world completion get the layout's fanfare instead.
                if (
                    page.props.flash?.game_result?.status === 'success' &&
                    !hasLevelUp &&
                    !hasWorldCompletion
                ) {
                    playSound('coin');
                }

                const afterWorldCompletion = () => {
                    if (hasWorldCompletion) {
                        window.addEventListener(
                            'worldCompletionClosed',
                            function handler() {
                                window.removeEventListener(
                                    'worldCompletionClosed',
                                    handler,
                                );
                                navigateForward();
                            },
                        );
                    } else {
                        navigateForward();
                    }
                };

                if (hasLevelUp) {
                    window.addEventListener(
                        'levelUpClosed',
                        function handler() {
                            window.removeEventListener(
                                'levelUpClosed',
                                handler,
                            );
                            afterWorldCompletion();
                        },
                    );
                } else {
                    afterWorldCompletion();
                }
            },
        });
    }
</script>

<Layout {theme}>
    <LessonHeader lesson={actualLesson} {course_slug} {is_completed} />

    <div class="space-y-8 max-w-4xl mx-auto pb-4 relative z-10">
        {#if blocks.length === 0}
            <div class="bg-surface p-12 text-center shadow-2xl">
                <div
                    class="inline-block p-4 rounded-full bg-[color-mix(in_srgb,var(--text-color)_5%,transparent)] mb-4"
                >
                    <span class="text-3xl opacity-50">📜</span>
                </div>
                <p
                    class="text-[var(--text-color)] opacity-40 font-mono text-sm"
                >
                    This lesson is empty for now. Check back soon!
                </p>
            </div>
        {:else}
            {#each blocks as block, index (block.data.block_id)}
                <div
                    bind:this={blockRefs[index]}
                    data-block-index={index}
                    class="block-wrapper relative"
                >
                    {#if index === firstIncompleteIndex && firstIncompleteIndex > 0}
                        <div
                            class="absolute -top-3 left-6 z-30 pointer-events-none bg-[color-mix(in_srgb,var(--primary-color)_15%,transparent)] backdrop-blur border border-[color-mix(in_srgb,var(--primary-color)_40%,transparent)] text-[var(--primary-color)] text-[10px] font-mono tracking-widest uppercase px-2.5 py-1 rounded-md shadow-[0_0_15px_color-mix(in_srgb,var(--primary-color)_15%,transparent)]"
                        >
                            ▶ Resume
                        </div>
                    {/if}
                    {#if cleared_block_indices.includes(index)}
                        <div
                            class="absolute -top-3 right-6 z-30 pointer-events-none bg-emerald-500/10 backdrop-blur border border-emerald-500/40 text-emerald-400 text-[10px] font-mono tracking-widest uppercase px-2.5 py-1 rounded-md shadow-[0_0_15px_rgba(16,185,129,0.15)]"
                        >
                            ✓ Done
                        </div>
                    {/if}

                    {#if blockRegistry[block.type]}
                        {@const BlockComponent = blockRegistry[block.type]}
                        <BlockComponent
                            data={block.data}
                            {index}
                            lessonSlug={actualLesson.slug}
                            isAlreadyCleared={cleared_block_indices.includes(
                                index,
                            )}
                        />
                    {:else}
                        <div
                            class="p-4 bg-red-950/30 border border-red-500/50 text-red-400 rounded-md font-mono text-sm shadow-[0_0_15px_rgba(239,68,68,0.1)]"
                        >
                            This part of the lesson can't load right now.
                        </div>
                    {/if}
                </div>
            {/each}
        {/if}
    </div>

    <footer
        class="max-w-4xl mx-auto mt-16 pt-8 pb-24 border-t border-[color-mix(in_srgb,var(--text-color)_5%,transparent)] flex justify-between items-center gap-4 relative z-10"
    >
        <div>
            {#if previous_lesson_slug}
                <Link
                    href="/lessons/{previous_lesson_slug}"
                    class="px-5 py-3 rounded-xl border border-[color-mix(in_srgb,var(--text-color)_10%,transparent)] bg-surface text-sm font-bold uppercase tracking-wider text-[var(--text-color)] opacity-70 hover:opacity-100 hover:border-[var(--text-color)] transition-all flex items-center gap-2"
                >
                    <span>←</span> Back
                </Link>
            {/if}
        </div>

        <div class="flex flex-col items-end gap-2">
            {#if isAdvanceLocked}
                <p
                    class="text-xs sm:text-sm font-bold text-right text-[color-mix(in_srgb,var(--text-color)_70%,transparent)]"
                    aria-live="polite"
                >
                    🔒 {lockedMessage}
                </p>
            {/if}

            {#if next_lesson_slug}
                <button
                    onclick={handleAdvanceOrFinish}
                    disabled={claimForm.processing}
                    class="px-6 py-3 rounded-xl bg-[var(--primary-color)] text-sm font-black uppercase tracking-widest text-[var(--bg-color)] shadow-[0_4px_20px_color-mix(in_srgb,var(--primary-color)_30%,transparent)] hover:scale-[1.03] active:scale-[0.98] transition-all flex items-center gap-2 disabled:opacity-60 {isAdvanceLocked
                        ? 'opacity-60'
                        : ''}"
                >
                    {claimForm.processing ? 'Saving...' : 'Next'}
                    <span aria-hidden="true">
                        {isAdvanceLocked ? '🔒' : '→'}
                    </span>
                </button>
            {:else}
                <button
                    onclick={handleAdvanceOrFinish}
                    disabled={claimForm.processing}
                    class="px-6 py-3 rounded-xl text-sm font-black uppercase tracking-widest hover:scale-[1.03] active:scale-[0.98] transition-all flex items-center gap-2 disabled:opacity-60 text-[var(--bg-color)] {isAdvanceLocked
                        ? 'opacity-60'
                        : ''}"
                    style="background: var(--primary-color); box-shadow: 0 4px 25px color-mix(in srgb, var(--primary-color) 40%, transparent);"
                >
                    {isAdvanceLocked ? '🔒' : '🏆'}
                    {claimForm.processing
                        ? 'Collecting rewards...'
                        : 'Finish Quest'}
                </button>
            {/if}
        </div>
    </footer>

    {#if errorMessage}
        <div
            class="fixed bottom-24 md:bottom-8 left-1/2 -translate-x-1/2 z-[60] w-[90%] max-w-md bg-rose-950/90 backdrop-blur-xl border border-rose-500/50 text-rose-300 px-6 py-4 rounded-2xl shadow-[0_0_30px_rgba(225,29,72,0.2)] flex items-start gap-4 animate-fade-in-up"
        >
            <div class="text-2xl mt-0.5 animate-pulse">⚠️</div>
            <div class="flex-1 flex flex-col gap-1">
                <span
                    class="text-[10px] uppercase tracking-widest font-black text-rose-500"
                >
                    Not yet!
                </span>
                <span class="font-mono text-sm font-medium leading-relaxed">
                    {errorMessage}
                </span>
            </div>
            <button
                onclick={() => (errorMessage = '')}
                class="opacity-50 hover:opacity-100 hover:text-white transition-colors text-lg"
                aria-label="Close notification"
            >
                ✕
            </button>
        </div>
    {/if}
</Layout>

<style>
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translate(-50%, 20px);
        }
        to {
            opacity: 1;
            transform: translate(-50%, 0);
        }
    }
    .animate-fade-in-up {
        animation: fadeInUp 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275)
            forwards;
    }
</style>
