import type { Config } from 'tailwindcss';

export default {
  content: ['./index.html', './src/**/*.{ts,tsx}'],
  theme: {
    extend: {
      colors: {
        border: 'hsl(214 18% 88%)',
        surface: 'hsl(0 0% 100%)',
        muted: 'hsl(210 18% 96%)',
        ink: 'hsl(220 18% 16%)',
        accent: 'hsl(188 76% 32%)',
        danger: 'hsl(0 70% 45%)',
      },
      boxShadow: {
        panel: '0 1px 2px rgb(16 24 40 / 0.08)',
      },
    },
  },
  plugins: [],
} satisfies Config;
