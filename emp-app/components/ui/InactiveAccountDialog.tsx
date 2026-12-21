"use client";

import { Dialog, DialogContent, DialogTitle } from "@/components/ui/dialog";
import Cookies from "js-cookie";
import { useRouter } from "next/navigation";
import React from "react";
import { useQueryClient } from "@tanstack/react-query";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

interface InactiveAccountDialogProps {
  isOpen: boolean;
  onClose: () => void;
  errorMessage?: string;
}

export const InactiveAccountDialog: React.FC<InactiveAccountDialogProps> = ({
  isOpen,
  onClose,
  errorMessage,
}) => {
  const router = useRouter();
  const queryClient = useQueryClient();
  const { translate } = useTranslation();

  const handleBackToLogin = () => {
    Cookies.remove("accountId");
    Cookies.remove("token");
    Cookies.remove("sessionStart");

    queryClient.removeQueries({
      queryKey: [["loyalty", "getLoyaltyAcc"]],
      exact: false,
    });

    onClose();

    setTimeout(() => {
      router.push("/signup");
    }, 100);
  };

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent
        className="sm:max-w-sm p-6 gap-0 bg-white rounded-2xl"
        hideCloseButton
        onInteractOutside={(e) => {
          e.preventDefault();
        }}
        onEscapeKeyDown={(e) => {
          e.preventDefault();
        }}
      >
        <DialogTitle className="sr-only">Inactive Account</DialogTitle>

        <div className="flex flex-col items-center text-center">
          {/* Error Icon */}
          <div className="mb-4">
            <img
              src="/images/ErrorExclamationMark.svg"
              alt="Error"
              className="w-full h-full"
            />
          </div>

          <h2 className="text-xl font-bold text-primary mb-2">
            {translate("InactiveAccount")}
          </h2>

          <p className="text-primary font-secondary-bold mb-1">
            {translate("AccountBeenInactive")}
          </p>
          <p className="text-primary mx-auto text-center mb-6">
             {translate("ContactCustomerService")}
          </p>

          <button
            onClick={handleBackToLogin}
            className="w-full py-3 px-4 bg-primary text-white font-primary rounded-full hover:bg-primary/90 transition-colors"
          >
            {translate("BackToLoginSignup")}
          </button>
        </div>
      </DialogContent>
    </Dialog>
  );
};