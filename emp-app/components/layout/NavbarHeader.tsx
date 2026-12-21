"use client";

import { ChevronLeft } from "lucide-react";
import { useRouter } from "next/navigation";

export function NavbarHeader({
  title,
  backUrl,
  onClose,
  onBack,
  showBackButton = true, // Defaults to true to maintain existing behavior
}: {
  title: string;
  backUrl?: string;
  onClose?: () => void;
  onBack?: () => void;
  showBackButton?: boolean;
}) {
  const router = useRouter();

  const handleBackClick = () => {
    if (onClose) {
      return onClose();
    } else if (onBack) {
      return onBack();
    } else if (backUrl) {
      return router.push(backUrl);
    } else {
      return router.back();
    }
  };

  return (
    <header className="bg-primary font-secondary font-bold text-primary p-4 flex items-center justify-between">
      {showBackButton ? (
        <button type="button" onClick={handleBackClick}>
          <ChevronLeft className="w-6 h-6" />
        </button>
      ) : (
        <div className="w-6" /> // Placeholder to keep title centered
      )}
      <h1 className="text-xl font-bold text-primary-foreground">{title}</h1>
      <div className="w-6" />
    </header>
  );
}