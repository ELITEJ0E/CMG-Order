"use client";

import { useRouter } from "next/navigation";
import {
  ChevronLeft,
  ChevronRight,
  Shield,
  FileText,
  CreditCard,
  Calendar,
} from "lucide-react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import SubNavBar from "@/app/SubNavBar";

export default function Page() {
  const router = useRouter();
  const { translate } = useTranslation();

  const policyItems = [
    {
      icon: Shield,
      iconSrc: "/images/PrivacyPolicy.svg",
      label: translate("PrivacyPolicy"),
      path: "/profile/settings/policy/privacy_policy",
    },
    // {
    //   icon: FileText,
    //   iconSrc: "/images/RefundPolicy.svg",
    //   label: translate("RefundPolicy"),
    //   path: "/profile/settings/policy/refund_policy",
    // },
    // {
    //   icon: FileText,
    //   iconSrc: "/images/Loyalty_rewards.svg",
    //   label: translate("LoyaltyRewardsPolicy"),
    //   path: "/profile/settings/policy/loyalty_rewards_policy",
    // },
    // {
    //   icon: CreditCard,
    //   iconSrc: "/images/CreditPolicy.svg",
    //   label: translate("CreditPolicy"),
    //   path: "/profile/settings/policy/credit_policy",
    // },
    // {
    //   icon: Calendar,
    //   iconSrc: "/images/ReservationPolicy.svg",
    //   label: translate("ReservationPolicy"),
    //   path: "/profile/settings/policy/reservation_policy",
    // },
  ];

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
        <h1 className="text-lg font-medium">{translate("Policy")}</h1>
      </header>

      <div className="flex-1 overflow-y-auto">
        <main className="bg-white mt-0">
          <div className="divide-y divide-gray-100">
            {policyItems.map((item, idx) => (
              <button
                key={idx}
                onClick={() => router.push(item.path)}
                className="w-full flex items-center justify-between px-6 py-5 hover:bg-gray-50 transition-colors"
              >
                <div className="flex items-center gap-4">
                  <img
                    src={item.iconSrc}
                    alt={item.label}
                    className="w-6 h-6"
                  />
                  <span className="font-medium text-lg text-primary-foreground font-primary">
                    {item.label}
                  </span>
                </div>
                <ChevronRight size={20} className="text-primary-foreground" />
              </button>
            ))}
          </div>
        </main>
      </div>
      <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
        <SubNavBar activePage="Profile" />
      </div>
    </div>
  );
}
