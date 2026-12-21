"use client";

import { useEffect, useState } from "react";
import { cn } from "@/lib/utils";
import {
  ChevronLeft,
  Smartphone,
  CreditCard,
  Landmark,
  Shield,
} from "lucide-react";

interface PaymentSheetProps {
  isOpen: boolean;
  onClose: () => void;
  grandTotal: number;
  orderDetails?: {
    orderId: string;
    customerName: string;
    customerMobile: string;
    description?: string;
  };
  onPaymentSuccess?: () => void;
}

export default function PaymentSheet({
  isOpen,
  onClose,
  grandTotal,
  orderDetails = {
    orderId: `ORDER-${Date.now()}`,
    customerName: "Guest",
    customerMobile: "",
    description: "Subway Order",
  },
  onPaymentSuccess,
}: PaymentSheetProps) {
  const [isClosing, setIsClosing] = useState(false);
  const [selectedMethod, setSelectedMethod] = useState("Card");
  const [selectedBank, setSelectedBank] = useState<string | null>(null);
  const [selectedEWallet, setSelectedEWallet] = useState<string | null>(null);
  const [agreeToTerms, setAgreeToTerms] = useState(false);

  useEffect(() => {
    if (isOpen) {
      setIsClosing(false);
      document.body.style.overflow = "hidden";
      window.history.pushState({ sheet: "payment" }, "");
    } else {
      document.body.style.overflow = "";
    }

    const handlePopState = () => {
      if (isOpen) {
        handleClose();
      }
    };

    window.addEventListener("popstate", handlePopState);
    return () => {
      document.body.style.overflow = "";
      window.removeEventListener("popstate", handlePopState);
    };
  }, [isOpen]);

  const handleClose = () => {
    setIsClosing(true);
    setTimeout(() => {
      onClose();
      setIsClosing(false);
    }, 300);
  };

  const paymentOptions = [
    {
      id: "Card",
      label: "Card",
      icon: CreditCard,
    },
    {
      id: "Online",
      label: "Online Banking",
      icon: Landmark,
    },
    {
      id: "E-Wallet",
      label: "QR and e-Wallet",
      icon: Smartphone,
    },
  ];

  const eWallets = [
    { id: "tng", name: "Touch 'n Go", logo: "/images/PaymentTng.svg" },
    { id: "grab", name: "Grab Pay", logo: "/images/PaymentGrab.svg" },
    { id: "boost", name: "Boost", logo: "/images/PaymentBoost.svg" },
  ];

  const onlineBanking = [
    { id: "publicbank", name: "Public Bank", logo: "/images/PaymentBoost.svg" },
    { id: "maybank", name: "Maybank", logo: "/images/PaymentGrab.svg" },
    { id: "cimb", name: "CIMB Bank", logo: "/images/PaymentTng.svg" },
    { id: "rhb", name: "RHB Bank", logo: "/images/PaymentBoost.svg" },
    {
      id: "hongleong",
      name: "Hong Leong Bank",
      logo: "/images/PaymentGrab.svg",
    },
    { id: "ambank", name: "AmBank", logo: "/images/PaymentTng.svg" },
  ];

  const generateFiuuPaymentUrl = () => {
    const baseUrl =
      "https://pay.merchant.razer.com/RMS/pay/subway_Dev/indexAN.php";

    const orderId =
      orderDetails.orderId ||
      `SUBWAY-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;

    const vcode = generateVCode(orderId, grandTotal);

    const params = new URLSearchParams({
      amount: grandTotal.toFixed(2),
      orderid: orderId,
      cur: "MYR",
      vcode: vcode,
      bill_desc: orderDetails.description || "Subway Order",
      guest_checkout: "0",
      bill_name: orderDetails.customerName || "Guest",
      bill_mobile: orderDetails.customerMobile || "60123456789",
      pay_method:
        selectedMethod === "E-Wallet"
          ? "ewallet"
          : selectedMethod === "Online"
            ? "fpx"
            : "card",
    });

    if (selectedMethod === "E-Wallet" && selectedEWallet) {
      params.append("ewallet_channel", selectedEWallet);
    } else if (selectedMethod === "Online" && selectedBank) {
      params.append("bank_channel", selectedBank);
    }

    return `${baseUrl}?${params.toString()}`;
  };

  const generateVCode = (orderId: string, amount: number) => {
    const merchantKey = "YOUR_MERCHANT_KEY";
    const str = `${orderId}${amount.toFixed(2)}MYR${merchantKey}`;
    return btoa(str).substring(0, 32);
  };

  const handlePayNow = () => {
    if (!agreeToTerms) {
      alert("Please agree to the Terms of Service & Privacy Policy");
      return;
    }

    const paymentUrl = generateFiuuPaymentUrl();

    console.log("Redirecting to Fiuu payment:", paymentUrl);
    console.log("Payment method:", selectedMethod);
    console.log("Total amount:", grandTotal);

    window.open(paymentUrl, "_blank");

    onPaymentSuccess?.();
    handleClose();
  };

  const isPaymentMethodSelected = () => {
    if (selectedMethod === "E-Wallet") return selectedEWallet !== null;
    if (selectedMethod === "Online") return selectedBank !== null;
    if (selectedMethod === "Card") return true;
    return false;
  };

  return (
    <>
      <div
        className={cn(
          "fixed inset-0 bg-black/60 z-50 transition-opacity duration-300",
          isOpen && !isClosing
            ? "opacity-100 pointer-events-auto"
            : "opacity-0 pointer-events-none",
        )}
        onClick={handleClose}
      />

      <div
        className={cn(
          "fixed right-0 top-0 h-full w-full max-w-md bg-gray-100 shadow-xl z-50 transition-transform duration-300 ease-out flex flex-col",
          isOpen && !isClosing ? "translate-x-0" : "translate-x-full",
        )}
      >
        <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center flex-shrink-0">
          <button onClick={handleClose} className="mr-4">
            <ChevronLeft className="h-6 w-6 text-primary" />
          </button>
          <h1 className="flex-1 text-center text-lg font-bold text-primary">
            Select Payment Method
          </h1>
          <div className="w-6" />
        </div>

        <div className="flex-1 overflow-y-auto scrollbar-hide">
          <div className="px-4 space-y-3 pt-4">
            {paymentOptions.map((option) => {
              const Icon = option.icon;
              return (
                <button
                  key={option.id}
                  onClick={() => {
                    setSelectedMethod(option.id);
                    setSelectedBank(null);
                    setSelectedEWallet(null);
                  }}
                  className={cn(
                    "w-full p-4 rounded-2xl flex items-center border-2 transition-all",
                    selectedMethod === option.id
                      ? "border-tertiary bg-primary"
                      : "border-gray-200 bg-primary",
                  )}
                >
                  <Icon
                    className={cn(
                      "w-5 h-5 mr-3",
                      selectedMethod === option.id
                        ? "text-tertiary"
                        : "text-primary-foreground/40",
                    )}
                  />
                  <span
                    className={cn(
                      "text-left flex-1 font-medium",
                      selectedMethod === option.id
                        ? "text-tertiary"
                        : "text-primary-foreground/60",
                    )}
                  >
                    {option.label}
                  </span>
                  {selectedMethod === option.id && (
                    <div className="w-5 h-5 bg-tertiary rounded-full flex items-center justify-center">
                      <svg
                        className="w-3 h-3 text-primary"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                      >
                        <path
                          strokeLinecap="round"
                          strokeLinejoin="round"
                          strokeWidth={3}
                          d="M5 13l4 4L19 7"
                        />
                      </svg>
                    </div>
                  )}
                </button>
              );
            })}
          </div>

          <div className="px-4 mt-4">
            <div className="flex items-center gap-2 text-primary-foreground/50 text-xs">
              <Shield className="w-4 h-4" />
              <span>Please ensure all payment details are accurate.</span>
            </div>
          </div>

          {selectedMethod === "E-Wallet" && (
            <div className="px-4 mt-6">
              <h2 className="text-sm font-semibold text-primary-foreground mb-3">
                Select e-Wallet
              </h2>
              <div className="grid grid-cols-3 gap-3">
                {eWallets.map((wallet) => (
                  <button
                    key={wallet.id}
                    onClick={() => setSelectedEWallet(wallet.id)}
                    className={cn(
                      "bg-primary rounded-xl border-2 p-3 flex flex-col items-center transition-all",
                      selectedEWallet === wallet.id
                        ? "border-tertiary"
                        : "border-gray-200 hover:border-gray-300",
                    )}
                  >
                    <div className="w-12 h-12 rounded-lg overflow-hidden flex items-center justify-center mb-2">
                      <img
                        src={wallet.logo}
                        alt={wallet.name}
                        className="w-full h-full object-contain"
                      />
                    </div>
                    <span className="text-xs font-medium text-primary-foreground text-center">
                      {wallet.name}
                    </span>
                  </button>
                ))}
              </div>
            </div>
          )}

          {selectedMethod === "Online" && (
            <div className="px-4 mt-6">
              <h2 className="text-sm font-semibold text-primary-foreground mb-3">
                Select Bank
              </h2>
              <div className="grid grid-cols-2 gap-3">
                {onlineBanking.map((bank) => (
                  <button
                    key={bank.id}
                    onClick={() => setSelectedBank(bank.id)}
                    className={cn(
                      "bg-primary rounded-xl border-2 p-3 flex items-center gap-3 transition-all",
                      selectedBank === bank.id
                        ? "border-tertiary"
                        : "border-gray-200 hover:border-gray-300",
                    )}
                  >
                    <div className="w-10 h-10 rounded-lg overflow-hidden flex items-center justify-center bg-gray-50">
                      <img
                        src={bank.logo}
                        alt={bank.name}
                        className="w-8 h-8 object-contain"
                      />
                    </div>
                    <span className="text-sm font-medium text-primary-foreground">
                      {bank.name}
                    </span>
                  </button>
                ))}
              </div>
            </div>
          )}

          {selectedMethod === "Card" && (
            <div className="px-4 mt-6">
              <div className="bg-primary rounded-xl border-2 border-gray-200 p-4">
                <p className="text-sm text-primary-foreground/60 text-center">
                  You will be redirected to a secure payment page to enter your
                  card details.
                </p>
              </div>
            </div>
          )}

          <div className="px-4 mt-6 pb-4">
            <label className="flex items-start gap-2 cursor-pointer">
              <input
                type="checkbox"
                checked={agreeToTerms}
                onChange={(e) => setAgreeToTerms(e.target.checked)}
                className="mt-0.5 w-4 h-4 accent-tertiary"
              />
              <span className="text-xs text-primary-foreground/60">
                By continuing, you have read and agree to the{" "}
                <a href="#" className="text-tertiary underline">
                  Terms of Service & Privacy Policy
                </a>
                .
              </span>
            </label>
          </div>
        </div>

        <div className="sticky bottom-0 flex-shrink-0 p-4 border-t border-gray-200 bg-primary shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.1)]">
          <div className="flex items-center justify-between mb-4">
            <span className="text-base font-bold text-primary-foreground">
              Total
            </span>
            <span className="text-xl font-bold text-primary-foreground">
              RM {grandTotal.toFixed(2)}
            </span>
          </div>

          <div className="flex gap-3">
            <button
              onClick={handleClose}
              className="flex-1 py-4 rounded-full font-medium text-primary-foreground/60 border-2 border-gray-300 text-base transition-all hover:bg-gray-50"
            >
              Cancel
            </button>
            <button
              className={cn(
                "flex-1 py-4 rounded-full font-bold text-primary-foreground text-base flex items-center justify-center gap-2 transition-all shadow-md",
                isPaymentMethodSelected() && agreeToTerms
                  ? "bg-tertiary-foreground hover:bg-tertiary-foreground/90 active:scale-95"
                  : "bg-gray-300 cursor-not-allowed",
              )}
              style={
                isPaymentMethodSelected() && agreeToTerms
                  ? { background: "#FFC107" }
                  : {}
              }
              onClick={handlePayNow}
              disabled={!isPaymentMethodSelected() || !agreeToTerms}
            >
              Pay MYR {grandTotal.toFixed(2)}
            </button>
          </div>

          <div className="flex items-center justify-center gap-1 mt-3 text-primary-foreground/40 text-xs">
            <Shield className="w-3 h-3" />
            <span>Your transaction is secured with SSL encryption</span>
          </div>
        </div>
      </div>
    </>
  );
}
