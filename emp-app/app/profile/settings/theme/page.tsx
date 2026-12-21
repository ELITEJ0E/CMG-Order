"use client";

import { ChevronLeft, Check } from "lucide-react";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";
import { useMutation } from "@tanstack/react-query";
import { setTheme } from "./action";
import { toast } from "sonner";
import { useRouter } from "next/navigation";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

const colorSelect = [
  {
    name: "DEMO",
    primary: "20 42.9% 95.9%",
    primaryFg: "180.0 56.8% 14.5%",
    secondary: "180.0 56.8% 14.5%",
    secondaryFg: "20 42.9% 95.9%",
    tertiary: "35.5 52.4% 91.8%",
    tertiaryFg: "156 100% 27%",
  },
  {
    name: "madamkwan2",
    primary: "20 42.9% 95.9%",
    primaryFg: "180.0 56.8% 14.5%",
    secondary: "180.0 56.8% 14.5%",
    secondaryFg: "20 42.9% 95.9%",
    tertiary: "35.5 52.4% 91.8%",
    tertiaryFg: "156 100% 27%",
  },
  {
    name: "madamkwan",
    primary: "180.0 56.8% 14.5%",
    primaryFg: "34.1 53.6% 59.4%",
    secondary: "34.1 53.6% 59.4%",
    secondaryFg: "180.0 56.8% 14.5%",
    tertiary: "35.5 52.4% 91.8%",
    tertiaryFg: "156 100% 27%",
  },
  {
    name: "eios",
    primary: "358 58% 25%",
    primaryFg: "34.1 53.6% 59.4%",
    secondary: "34.1 53.6% 59.4%",
    secondaryFg: "358 58% 25%",
    tertiary: "35.5 52.4% 91.8%",
    tertiaryFg: "156 100% 27%",
  },
  {
    name: "default",
    primary: "358 58% 25%",
    primaryFg: "34.1 53.6% 59.4%",
    secondary: "34.1 53.6% 59.4%",
    secondaryFg: "358 58% 25%",
    tertiary: "35.5 52.4% 91.8%",
    tertiaryFg: "156 100% 27%",
  },
];

export default function Page() {
  const utils = api.useUtils();
  const router = useRouter();
  const { translate } = useTranslation();
  const { mutate, variables: selectedTheme } = useMutation({
    mutationFn: async ({ theme }: { theme: string }) => {
      setTheme(theme);
    },
    onSuccess: () => {
      setTimeout(() => {
        utils.theme.getTheme.invalidate();
        toast.success(translate("ThemeUpdated"));
        router.push("/home");
      }, 1000);
    },
  });

  const currentTheme = selectedTheme?.theme;

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-[#F7F7F7] overflow-hidden">
      {/* Header */}
      <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
        <button
          onClick={() => router.push("/profile/settings")}
          className="absolute left-4 text-white"
        >
          <ChevronLeft size={24} />
        </button>
        <h1 className="text-lg font-bold">{translate("Theme")}</h1>
      </header>

      <div className="flex-1 overflow-y-auto">
        <main className="bg-white mt-0">
          <div className="divide-y divide-gray-100">
            {colorSelect.map((item) => (
              <button
                key={item.name}
                onClick={() => mutate({ theme: item.name })}
                className="w-full px-6 py-5 flex items-center justify-between hover:bg-gray-50 transition-colors"
              >
                <span className="font-black text-lg text-black">
                  {item.name}
                </span>
                {currentTheme === item.name && (
                  <Check className="w-5 h-5 text-tertiary" strokeWidth={2.5} />
                )}
              </button>
            ))}
          </div>
        </main>
      </div>
    </div>
  );
}
