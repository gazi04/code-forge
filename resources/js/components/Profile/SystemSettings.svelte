<script>
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';

    let { preferences, name: _name = '', profileUrl = '' } = $props();

    const initialPreferences = untrack(() => preferences);
    const form = useForm({
        background_audio: initialPreferences.background_audio,
        sound_effects: initialPreferences.sound_effects,
        accessibility_mode: initialPreferences.accessibility_mode,
        public_profile: initialPreferences.public_profile ?? true,
    });

    let copied = $state(false);

    function toggle(key) {
        form[key] = !form[key];
        form.put('/profile/settings', { preserveScroll: true });
    }

    function copyLink() {
        navigator.clipboard.writeText(profileUrl).then(() => {
            copied = true;
            setTimeout(() => (copied = false), 2000);
        });
    }
</script>

<div class="bg-surface rounded-2xl p-6">
    <h2
        class="text-base font-black text-[var(--text-color)] tracking-tight mb-5"
    >
        System Settings
    </h2>

    <div class="space-y-3">
        {#each [{ key: 'background_audio', label: 'Background Audio', icon: '🎵', description: 'Play ambient music during lessons' }, { key: 'sound_effects', label: 'Sound Effects', icon: '🔊', description: 'Play sounds on interactions and rewards' }, { key: 'accessibility_mode', label: 'Accessibility Mode', icon: '♿', description: 'Calmer screen: less motion, plain backgrounds' }, { key: 'public_profile', label: 'Public Profile', icon: '🌐', description: 'Allow anyone to view your profile at ' + profileUrl }] as setting (setting.key)}
            <div
                class="flex items-center justify-between gap-4 p-4 rounded-xl bg-[color-mix(in_srgb,var(--text-color)_4%,transparent)] border border-[color-mix(in_srgb,var(--text-color)_8%,transparent)]"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <span class="text-xl leading-none shrink-0">
                        {setting.icon}
                    </span>
                    <div class="min-w-0">
                        <p
                            class="text-sm sm:text-base font-semibold text-[var(--text-color)]"
                        >
                            {setting.label}
                        </p>
                        <p
                            class="text-xs text-[color-mix(in_srgb,var(--text-color)_45%,transparent)] font-mono mt-0.5 break-words"
                        >
                            {setting.description}
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    role="switch"
                    aria-label={setting.label}
                    aria-checked={form[setting.key]}
                    onclick={() => toggle(setting.key)}
                    disabled={form.processing}
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-300 focus:outline-none focus:ring-2 focus:ring-[var(--primary-color)] focus:ring-offset-2 focus:ring-offset-black disabled:opacity-50
                        {form[setting.key]
                        ? 'bg-[var(--primary-color)]'
                        : 'bg-white/10'}"
                >
                    <span
                        class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform duration-300
                            {form[setting.key]
                            ? 'translate-x-6'
                            : 'translate-x-1'}"
                    ></span>
                </button>
            </div>
        {/each}
    </div>

    {#if profileUrl && (preferences.public_profile ?? true)}
        <div
            class="mt-4 flex items-center gap-3 px-4 py-3 rounded-xl bg-[color-mix(in_srgb,var(--primary-color)_5%,transparent)] border border-[color-mix(in_srgb,var(--primary-color)_20%,transparent)]"
        >
            <span
                class="text-xs font-mono text-[color-mix(in_srgb,var(--text-color)_45%,transparent)] truncate flex-1"
            >
                {profileUrl}
            </span>
            <button
                type="button"
                onclick={copyLink}
                class="shrink-0 text-xs font-bold uppercase tracking-widest px-3 py-1.5 rounded-lg border transition-all duration-200 text-[var(--primary-color)] border-[color-mix(in_srgb,var(--primary-color)_30%,transparent)] bg-[color-mix(in_srgb,var(--primary-color)_8%,transparent)] hover:bg-[color-mix(in_srgb,var(--primary-color)_15%,transparent)]"
            >
                {copied ? '✓ Copied' : 'Copy'}
            </button>
        </div>
    {/if}
</div>
