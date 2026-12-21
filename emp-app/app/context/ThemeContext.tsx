"use client";
import { api } from "@/trpc/react";
import React, {
  createContext,
  useContext,
  type ReactNode,
  useEffect,
  useState,
} from "react";
import { type ThemeResponse } from "../layout";
import LoadingAnimation from "@/components/loadingAnimation";

type ThemeProps = {
  data: ThemeResponse | undefined;
};

export const ThemeContext = createContext<ThemeProps>({
  data: undefined,
});

export function ThemeProvider({ children }: { children: ReactNode }) {
  const [hasLoadedOnce, setHasLoadedOnce] = useState(false);

  const { data, isLoading } = api.theme.getTheme.useQuery(
    {},
    {
      staleTime: 1000 * 60 * 60,
      refetchOnWindowFocus: false,
      refetchOnMount: false,
      refetchOnReconnect: false,
      retry: 1,
    },
  );

  useEffect(() => {
    if (data) {
      const cssVariables = {
        "--primary": data.primary,
        "--primary-foreground": data.primaryForeground,
        "--secondary": data.secondary,
        "--secondary-foreground": data.secondaryForeground,
        "--tertiary": data.tertiary,
        "--tertiary-foreground": data.tertiaryForeground,
        "--quaternary-foreground": data.quaternaryForeground,
      } as Record<string, string>;

      Object.entries(cssVariables).forEach(([property, value]) => {
        document.documentElement.style.setProperty(property, value);
      });

      setHasLoadedOnce(true);
    }
  }, [data]);

  if (!hasLoadedOnce && isLoading) {
    return <LoadingAnimation />;
  }

  return (
    <ThemeContext.Provider value={{ data }}>{children}</ThemeContext.Provider>
  );
}

export function useTheme() {
  const context = useContext(ThemeContext);
  if (context === undefined) {
    throw new Error("useThemeContext must be used within ThemeProvider");
  }
  return context;
}
