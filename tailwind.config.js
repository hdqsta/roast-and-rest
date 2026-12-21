import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                // Roast & Rest (nilai di resources/css/app.css)
                body: 'var(--font-body)',
                display: 'var(--font-display)',
                mono: 'var(--font-mono)',
            },
            colors: {
                paper: { DEFAULT: 'var(--color-paper)', 2: 'var(--color-paper-2)', 3: 'var(--color-paper-3)' },
                ink: { DEFAULT: 'var(--color-ink)', 2: 'var(--color-ink-2)' },
                muted: 'var(--color-muted)',
                rule: 'var(--color-rule)',
                surface: 'var(--color-surface)',
                accent: { DEFAULT: 'var(--color-accent)', ink: 'var(--color-accent-ink)' },
                focus: 'var(--color-focus)',
                receipt: 'var(--color-receipt)',
                photo: 'var(--color-photo)',
                error: 'var(--color-error)',
                success: 'var(--color-success)',
            },
            borderRadius: {
                card: 'var(--radius-card)',
                ctl: 'var(--radius-ctl)',
            },
            opacity: {
                35: '0.35',
                45: '0.45',
                55: '0.55',
            },
        },
    },

    plugins: [forms],
};
