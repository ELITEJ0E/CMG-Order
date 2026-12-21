"use client";

import { useRouter } from "next/navigation";
import {
  ChevronRight,
  UserCircle,
  UserPlus,
  Settings,
  HelpCircle,
  Mail,
  LogOut,
} from "lucide-react";
import SubNavBar from "@/app/SubNavBar";
import { useContext, useState } from "react";
import { ThemeContext } from "@/app/context/ThemeContext";
import { profileCompleteCalculate } from "./ProfileCompletionCalculate";
import Cookies from "js-cookie";
import { api } from "@/trpc/react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useAppContext } from "../context/AppContext";

export default function ProfilePage() {
  const router = useRouter();
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();
  const authCookies = Cookies.get("accountId");
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const { setToken, phoneNumber, setPhoneNumber, clearAllAppContext } =
    useAppContext();

  const { data: accData, refetch: refetchAccData } =
    api.loyalty.getLoyaltyAcc.useQuery(
      { accID: authCookies ?? "", brandId: storeBrand },
      { enabled: !!authCookies },
    );

  const { data: pointsResponse, isLoading: isLoadingPoints } =
    api.loyalty.getUserPoints.useQuery(
      { accID: authCookies ?? "" },
      {
        enabled: !!authCookies,
        placeholderData: { points: [] },
      },
    );

  const { data: voucherResponse, isLoading: isLoadingVoucher } =
    api.post.getVouchers.useQuery(
      { accountId: authCookies ?? "", lang: "en" },
      {
        enabled: !!authCookies,
        placeholderData: { vouchers: [] },
      },
    );

  const accountName = accData?.account?.accName ?? "";
  const displayName = accData?.account?.displayName ?? "";
  const accPoints = pointsResponse?.points.totalPoints ?? 0;
  const isLoggedIn = !!authCookies;
  const voucherLength = voucherResponse?.vouchers?.length ?? 0;

  const requiredFields = [
    "accName",
    "acc_gender",
    "acc_email",
    "acc_dob",
    "acc_Addresses",
  ];

  const { completionPercentage } = profileCompleteCalculate(
    accData?.account,
    requiredFields,
  );

  const isProfileCompleted = completionPercentage >= 100;

  const handleProfileProgressClick = () => {
    if (!isProfileCompleted) {
      router.push("/profile/my_profile/edit_profile");
    }
  };

  const profileItems = [
    {
      icon: UserCircle,
      label: translate("Profile"),
      path: "/profile/my_profile/edit_profile",
    },
    {
      icon: UserPlus,
      label: translate("InviteFriends"),
      path: "/profile/refer",
    },
    {
      icon: Settings,
      label: translate("Settings"),
      path: "/profile/settings",
    },
    {
      icon: Mail,
      label: translate("ContactUs"),
      path: "/profile/contact_us",
    },
    { icon: HelpCircle, label: translate("FAQ"), path: "/profile/faq" },
    {
      icon: LogOut,
      label: translate("SignOut"),
      path: "signout",
      isSignOut: true,
    },
  ];
  
  const softwareVersion = {
    version: "1.0.3",
  };

  const handleLogout = () => {
    Cookies.remove("accountId");
    Cookies.remove("token");
    Cookies.remove("sessionStart");
    sessionStorage.removeItem("selectedMenuItem");
    setToken(null);
    setPhoneNumber(null);
    clearAllAppContext();
    router.push("/home");
  };

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-dvh min-h-0 bg-primary overflow-hidden select-none">
      <div className="flex-1 min-h-0 overflow-y-auto scrollbar-hide pb-[calc(6rem+env(safe-area-inset-bottom))]">
        <header className="bg-tertiary py-4 flex items-center justify-center text-primary sticky top-0 z-10">
          <h1 className="text-lg font-medium">{translate("Profile")}</h1>
        </header>

        <main className="flex-1 bg-primary">
          <div className="px-6 py-6">
            <div className="flex items-center gap-4 mb-6">
              <div className="w-16 h-16 rounded-full bg-tertiary flex items-center justify-center overflow-hidden relative">
                <img
                  src={theme?.data?.pointIcon}
                  alt="Subway Logo"
                  className="w-full h-full"
                />
              </div>
              <div>
                <p className="text-primary-foreground font-bold text-sm">
                  {translate("Hello")}
                </p>
                {(() => {
                  const text = isLoggedIn ? accountName : translate("Guest");
                  const truncated = text.length > 25 ? text.slice(0, 25) : text;

                  return (
                    <h2
                      className="text-primary-foreground font-bold text-xl tracking-tight"
                      title={text}
                    >
                      {truncated}
                    </h2>
                  );
                })()}
              </div>
            </div>

            <div className="flex items-center justify-between mb-6 px-2">
              <div
                className="flex items-center gap-2 cursor-pointer"
                onClick={() =>
                  router.push(authCookies ? "/rewards" : "/signup")
                }
              >
                <img src={theme?.data?.pointIcon} alt="Subway Logo" />
                <span className="text-primary-foreground font-bold text-lg">
                  {isLoggedIn
                    ? `${accPoints.toLocaleString()} ${translate("Points")}`
                    : `0 ${translate("Points")}`}
                </span>
              </div>
              <div
                className="flex items-center gap-2 cursor-pointer"
                onClick={() =>
                  router.push(authCookies ? "/rewards" : "/signup")
                }
              >
                <div className="w-6 h-6 bg-tertiary rounded flex items-center justify-center">
                  <img src={theme?.data?.voucherIcon} alt="Voucher Icon" />
                </div>
                <span className="text-primary-foreground font-bold text-lg">
                  {voucherLength} {translate("Vouchers")}
                </span>
              </div>
            </div>

            <div
              onClick={handleProfileProgressClick}
              className={`bg-primary rounded-2xl p-4 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50 flex flex-col gap-3 ${!isProfileCompleted ? "cursor-pointer active:scale-[0.98] transition-transform" : ""}`}
            >
              <div className="flex items-center justify-between">
                <span className="text-primary-foreground font-normal">
                  {translate("Profile")} {completionPercentage}%
                </span>
                <div className="flex items-center gap-1.5">
                  <img src={theme?.data?.pointIcon} alt="Subway Logo" />
                  {!isProfileCompleted && (
                    <span className="text-primary-foreground font-bold text-xs">
                      {translate("GetPoints").replace("{points}", "100")}
                    </span>
                  )}
                  {!isProfileCompleted && (
                    <ChevronRight
                      size={16}
                      className="text-primary-foreground"
                    />
                  )}
                </div>
              </div>
              <div className="h-2.5 w-full bg-gray-100 rounded-full overflow-hidden">
                <div
                  className="h-full bg-gradient-to-r from-[#76D72F] to-tertiary rounded-full transition-all duration-500"
                  style={{ width: `${completionPercentage}%` }}
                />
              </div>
            </div>
          </div>

          <div className="mt-2">
            {profileItems.map((item, idx) => (
              <button
                key={idx}
                onClick={() => {
                  if (item.isSignOut) {
                    handleLogout();
                  } else if (item.path !== "#") {
                    router.push(item.path);
                  }
                }}
                className={`w-full flex items-center justify-between px-6 py-5 hover:bg-gray-50 transition-colors border-b border-gray-100 last:border-0 ${
                  item.isSignOut ? "text-red-500" : ""
                }`}
              >
                <div className="flex items-center gap-4">
                  <item.icon
                    size={24}
                    className={
                      item.isSignOut
                        ? "text-red-500"
                        : "text-primary-foreground"
                    }
                    strokeWidth={2}
                  />
                  <span
                    className={`font-medium text-lg ${item.isSignOut ? "text-red-500" : "text-primary-foreground"}`}
                  >
                    {item.label}
                  </span>
                </div>
                {!item.isSignOut && (
                  <ChevronRight size={20} className="text-primary-foreground" />
                )}
              </button>
            ))}
          </div>
        </main>
        <p className="flex justify-center items-center text-primary-foreground font-bold mt-3">
          {translate("Version")} {softwareVersion.version}
        </p>
      </div>

      <div className="flex-shrink-0">
        <SubNavBar activePage="Profile" />
      </div>
    </div>
  );
}
