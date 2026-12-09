
import {
    createContext,
    useContext,
    useEffect,
    useState,
    type ReactNode,
} from "react";

type Theme = "light" | "dark";

interface ThemeContextType {
    theme: Theme;
    setTheme: (theme: Theme) => void;
    toggleTheme: () => void;
}

const ThemeContext = createContext<ThemeContextType | undefined>(undefined);

export function ThemeProvider({ children }: { children: ReactNode }) {
    const [theme, setThemeState] = useState<Theme>("light");

    useEffect(() => {
        const savedTheme = localStorage.getItem("theme") as Theme | null;

        const initialTheme =
            savedTheme === "dark" || savedTheme === "light"
                ? savedTheme
                : "light";

        setThemeState(initialTheme);
        document.documentElement.classList.toggle(
            "dark",
            initialTheme === "dark"
        );
    }, []);

    const setTheme = (newTheme: Theme) => {
        setThemeState(newTheme);
        localStorage.setItem("theme", newTheme);

        document.documentElement.classList.toggle(
            "dark",
            newTheme === "dark"
        );
    };

    const toggleTheme = () => {
        const newTheme = theme === "dark" ? "light" : "dark";

        const root = document.documentElement;
        const rect = document.activeElement instanceof HTMLElement
            ? document.activeElement.getBoundingClientRect()
            : null;

        const x = rect ? rect.left + rect.width / 2 : window.innerWidth - 40;
        const y = rect ? rect.top + rect.height / 2 : 40;

        root.style.setProperty("--theme-x", `${x}px`);
        root.style.setProperty("--theme-y", `${y}px`);

        type TransitionDocument = Document & {
            startViewTransition?: (callback: () => void) => {
                finished: Promise<void>;
            };
        };

        const transitionDocument = document as TransitionDocument;

        if (transitionDocument.startViewTransition) {
            transitionDocument.startViewTransition(() => {
                setTheme(newTheme);
            });
        } else {
            setTheme(newTheme);
        }
    };

    return (
        <ThemeContext.Provider value={{ theme, setTheme, toggleTheme }}>
            {children}
        </ThemeContext.Provider>
    );
}

export function useTheme() {
    const context = useContext(ThemeContext);

    if (!context) {
        throw new Error("useTheme must be used inside ThemeProvider");
    }

    return context;
}
