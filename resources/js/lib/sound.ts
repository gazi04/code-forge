/**
 * Tiny synthesized sound effects (Web Audio API): no audio files, no
 * licensing, no dependency. Every call is a safe no-op on the server (SSR),
 * in browsers without Web Audio, or when the student turned sounds off.
 */

export type SoundName =
    'tap' | 'correct' | 'wrong' | 'coin' | 'fanfare' | 'sparkle';

interface Note {
    /** Frequency in Hz at the start of the note. */
    freq: number;
    /** Optional frequency the note glides to by its end. */
    toFreq?: number;
    /** Seconds after the sound starts. */
    at: number;
    /** Length in seconds. */
    duration: number;
    type: OscillatorType;
    /** Relative loudness, 0–1, scaled by the master volume. */
    volume?: number;
}

const MASTER_VOLUME = 0.2;

const SOUNDS: Record<SoundName, Note[]> = {
    tap: [{ freq: 880, at: 0, duration: 0.04, type: 'sine', volume: 0.35 }],
    correct: [
        { freq: 659, at: 0, duration: 0.12, type: 'triangle' },
        { freq: 988, at: 0.1, duration: 0.2, type: 'triangle' },
    ],
    // Gentle and short: kids hear this a lot, so no harsh buzzer.
    wrong: [
        {
            freq: 330,
            toFreq: 220,
            at: 0,
            duration: 0.25,
            type: 'sine',
            volume: 0.8,
        },
    ],
    coin: [
        { freq: 1319, at: 0, duration: 0.07, type: 'square', volume: 0.4 },
        { freq: 1760, at: 0.07, duration: 0.15, type: 'square', volume: 0.4 },
    ],
    fanfare: [
        { freq: 523, at: 0, duration: 0.12, type: 'triangle' },
        { freq: 659, at: 0.12, duration: 0.12, type: 'triangle' },
        { freq: 784, at: 0.24, duration: 0.12, type: 'triangle' },
        { freq: 1047, at: 0.36, duration: 0.4, type: 'triangle' },
    ],
    sparkle: [
        { freq: 1568, at: 0, duration: 0.08, type: 'sine', volume: 0.6 },
        { freq: 2093, at: 0.08, duration: 0.08, type: 'sine', volume: 0.6 },
        { freq: 2637, at: 0.16, duration: 0.2, type: 'sine', volume: 0.6 },
    ],
};

let enabled = true;
let context: AudioContext | null = null;

/** Follow the student's "Sound Effects" setting. */
export function setSoundEnabled(isEnabled: boolean): void {
    enabled = isEnabled;
}

function getContext(): AudioContext | null {
    if (typeof window === 'undefined' || !('AudioContext' in window)) {
        return null;
    }

    context ??= new AudioContext();

    // Browsers start the context suspended until a user gesture.
    if (context.state === 'suspended') {
        void context.resume();
    }

    return context;
}

/** Play a sound effect, optionally after a delay in milliseconds. */
export function playSound(name: SoundName, delayMs = 0): void {
    if (!enabled) {
        return;
    }

    try {
        const ctx = getContext();

        if (!ctx) {
            return;
        }

        const start = ctx.currentTime + delayMs / 1000;

        for (const note of SOUNDS[name]) {
            const oscillator = ctx.createOscillator();
            const gain = ctx.createGain();
            const noteStart = start + note.at;
            const noteEnd = noteStart + note.duration;
            const peak = MASTER_VOLUME * (note.volume ?? 1);

            oscillator.type = note.type;
            oscillator.frequency.setValueAtTime(note.freq, noteStart);

            if (note.toFreq) {
                oscillator.frequency.exponentialRampToValueAtTime(
                    note.toFreq,
                    noteEnd,
                );
            }

            // Short attack and exponential release avoid audible clicks.
            gain.gain.setValueAtTime(0.0001, noteStart);
            gain.gain.exponentialRampToValueAtTime(peak, noteStart + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, noteEnd);

            oscillator.connect(gain).connect(ctx.destination);
            oscillator.start(noteStart);
            oscillator.stop(noteEnd + 0.02);
        }
    } catch {
        // Audio is a nice-to-have; it must never break the lesson.
    }
}
