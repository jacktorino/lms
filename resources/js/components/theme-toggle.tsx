import { useAppearance } from '@/hooks/use-appearance';
import { Button } from '@/components/ui/button';
import { Moon, Sun } from 'lucide-react';

export function ThemeToggle() {
    const { resolvedAppearance, updateAppearance } = useAppearance();

    const toggleTheme = (event: React.MouseEvent<HTMLButtonElement>) => {
        const newTheme = resolvedAppearance === 'dark' ? 'light' : 'dark';

        const bounds = event.currentTarget.getBoundingClientRect();
        const x = event.clientX || bounds.left + bounds.width / 2;
        const y = event.clientY || bounds.top + bounds.height / 2;

        const root = document.documentElement;

        root.style.setProperty('--theme-x', `${x}px`);
        root.style.setProperty('--theme-y', `${y}px`);

        if (document.startViewTransition) {
            document.startViewTransition(() => {
                updateAppearance(newTheme);
            });
        } else {
            updateAppearance(newTheme);
        }
    };

    return (
        <Button
            variant="ghost"
            size="icon"
            onClick={toggleTheme}
            aria-label="Toggle dark mode"
            title="Toggle theme"
            className="relative overflow-hidden rounded-full"
        >
            {resolvedAppearance === 'dark' ? (
                <Sun className="h-5 w-5 transition-transform duration-300" />
            ) : (
                <Moon className="h-5 w-5 transition-transform duration-300" />
            )}
        </Button>
    );
}
