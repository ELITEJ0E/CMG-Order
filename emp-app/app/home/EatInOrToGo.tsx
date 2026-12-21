"use client";
import React, { useEffect, useState } from "react";
import Image from "next/image";
import { Button } from "@/components/ui/button";
import { useAppContext } from "../context/AppContext";
import { useTranslation } from "../context/LanguageContext/useTranslation";

interface EatInOrToGoProps {
  isOpen: boolean;
  onClose: () => void;
  onSelect: (orderType: "eat-in" | "to-go") => void;
  manageHistory?: boolean; 
}

export function EatInOrToGo({
  isOpen,
  onClose,
  onSelect,
  manageHistory = true,
}: EatInOrToGoProps) {
  const [isMounted, setIsMounted] = useState(false);
  const [isVisible, setIsVisible] = useState(false);
  const { translate } = useTranslation();
  const { orderType, setOrderType, setOrderTypeMenuPricing } = useAppContext();

  useEffect(() => {
    if (!isOpen || !manageHistory) return;

    const handlePopState = () => {
      onClose();
    };

    window.history.pushState({ EatInOrToGo: true }, "");
    window.addEventListener("popstate", handlePopState);

    return () => {
      window.removeEventListener("popstate", handlePopState);
    };
  }, [isOpen, onClose, manageHistory]);

  useEffect(() => {
    if (isOpen) {
      setIsMounted(true);
      setIsVisible(false);

      let frame = requestAnimationFrame(() => {
        frame = requestAnimationFrame(() => setIsVisible(true));
      });

      return () => cancelAnimationFrame(frame);
    }

    setIsVisible(false);
    const timer = setTimeout(() => setIsMounted(false), 400);
    return () => clearTimeout(timer);
  }, [isOpen]);

  const handleSelect = (orderType: "eat-in" | "to-go") => {
    const orderTypes = orderType === "eat-in" ? "eat-in" : "to-go";
    setOrderType(orderTypes);
    setOrderTypeMenuPricing(orderTypes);
    setIsVisible(false);
    setTimeout(() => {
      onSelect(orderType);
    }, 300);
  };

  if (!isMounted) return null;

  return (
    <div className="fixed inset-0 z-[60] flex items-end justify-center pointer-events-none">
      <div
        className={`fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity duration-300 pointer-events-auto ${
          isVisible ? "opacity-100" : "opacity-0"
        }`}
        onClick={onClose}
      />
      <div
        className={`w-full max-w-md bg-white rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-300 ${
          isVisible ? "translate-y-0" : "translate-y-full"
        }`}
      >
        <div className="flex-1 flex flex-col p-6">
          <div className="flex flex-col gap-4 mt-6">
            <Button
              onClick={() => handleSelect("eat-in")}
              className="w-full rounded-3xl py-8 bg-secondary/20 hover:bg-secondary/40 flex items-center justify-center gap-4 text-lg font-semibold"
            >
              <Image
                src="/images/eat_in_button.svg"
                alt="Eat In"
                width={48}
                height={48}
              />
              <span>{translate("EatIn")}</span>
            </Button>
            <Button
              onClick={() => handleSelect("to-go")}
              className="w-full rounded-3xl py-8 bg-tertiary-foreground hover:bg-tertiary-foreground/70 flex items-center justify-center gap-4 text-lg font-semibold"
            >
              <Image
                src="/images/to_go_button.svg"
                alt="To Go"
                width={48}
                height={48}
              />
              <span>{translate("ToGo")}</span>
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
}
