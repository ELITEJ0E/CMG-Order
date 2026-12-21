"use client";

import { useState, useEffect } from "react";
import { ChevronLeft, ChevronRight, Check, Bell } from "lucide-react";
// import { Switch } from "@/components/ui/switch";
// import { toast } from "sonner";
// import {
//   disableNotifications,
//   enableNotifications,
//   getNotificationState,
//   notifyFromApiResult,
// } from "@/lib/notifications";
import { useRouter } from "next/navigation";
import Cookies from "js-cookie";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { PWAInstallDialog } from "@/components/ui/PWAInstallDialog";
import { useAppContext } from "@/app/context/AppContext";
import SubNavBar from "@/app/SubNavBar";

export default function Page() {
  const router = useRouter();
  const { translate } = useTranslation();
  const [currentPage, setCurrentPage] = useState("settings");
  const lang = Cookies.get("lang");
  const [selectedLanguage, setSelectedLanguage] = useState(lang);

  const { deferredPrompt, setDeferredPrompt } = useAppContext();
  const [showInstallDialog, setShowInstallDialog] = useState(false);
  const [isIOS, setIsIOS] = useState(false);
  const [isDesktop, setIsDesktop] = useState(false);

  const languages = [
    { name: "English", code: "EN" },
    { name: "中文", code: "CN" },
    { name: "Bahasa Melayu", code: "BM" },
    { name: "한국어", code: "KR" },
  ];

  const [isStandalone, setIsStandalone] = useState(false);
  // const [notificationState, setNotificationState] =
  //   useState<ReturnType<typeof getNotificationState>>("unsupported");
  // const [isUpdatingNotifications, setIsUpdatingNotifications] = useState(false);

  // useEffect(() => {
  //   setNotificationState(getNotificationState());
  // }, []);

  // const handleNotificationToggle = async (enabled: boolean) => {
  //   setIsUpdatingNotifications(true);
  //   try {
  //     if (enabled) {
  //       const state = await enableNotifications();
  //       setNotificationState(state);
  //       if (state === "enabled") {
  //         toast.success("Notifications enabled");
  //         await notifyFromApiResult({
  //           title: "Notifications enabled",
  //           body: "You will receive updates while the app is open.",
  //         });
  //       } else if (state === "denied") {
  //         toast.error("Notifications are blocked. Allow them in browser settings.");
  //       } else if (state === "unsupported") {
  //         toast.error("Notifications are not supported on this device.");
  //       }
  //     } else {
  //       disableNotifications();
  //       setNotificationState("disabled");
  //       toast.success("Notifications disabled");
  //     }
  //   } finally {
  //     setIsUpdatingNotifications(false);
  //   }
  // };

  // const notificationsEnabled = notificationState === "enabled";
  // const notificationsUnavailable =
  //   notificationState === "unsupported" || notificationState === "denied";
  // const notificationStatus = notificationsEnabled
  //   ? "On"
  //   : notificationState === "denied"
  //     ? "Blocked"
  //     : notificationState === "unsupported"
  //       ? "Unavailable"
  //       : "Off";

  useEffect(() => {
    const userAgent = window.navigator.userAgent.toLowerCase();
    const isIOSDevice = /iphone|ipad|ipod/.test(userAgent);
    setIsIOS(isIOSDevice);

    const isDesktopDevice =
      !/android|webos|iphone|ipad|ipod|blackberry|iemobile|opera mini/i.test(
        userAgent,
      );
    setIsDesktop(isDesktopDevice);

    // Check if already installed (running in standalone mode)
    const standalone =
      window.matchMedia("(display-mode: standalone)").matches ||
      (window.navigator as any).standalone === true;
    setIsStandalone(standalone);
  }, []);

  const handleInstallClick = () => {
    setShowInstallDialog(true);
  };

  const clearDeferredPrompt = () => {
    setDeferredPrompt(null);
  };

  // const handleLanguageClick = () => {
  //   setCurrentPage("language");
  // };

  // const handleLanguageSelect = (language: string) => {
  //   setSelectedLanguage(language);
  //   Cookies.set("lang", language);
  //   setCurrentPage("settings");
  //   window.location.reload();
  // };

  const menuItems = [
    // ...(process.env.NEXT_PUBLIC_EMP_REF_URL !== "https://emp.cmg.com.my"
    //   ? [
    //       {
    //         icon: "/images/ThemeIcon.svg",
    //         label: translate("Theme"),
    //         onClick: () => router.push("/profile/settings/theme"),
    //         showChevron: true,
    //       },
    //     ]
    //   : []),
    {
      icon: "/images/SettingTerm.svg",
      label: translate("TermsOfService"),
      onClick: () => router.push("/profile/settings/terms_of_service"),
      showChevron: true,
    },
    {
      icon: "/images/SettingPolicy.svg",
      label: translate("Policy"),
      onClick: () => router.push("/profile/settings/policy"),
      showChevron: true,
    },
    ...(!isStandalone
      ? [
          {
            icon: "/images/Download.svg",
            label: translate("InstallShortcut"),
            onClick: handleInstallClick,
            showChevron: true,
          },
        ]
      : []),
  ];

  return (
    <>
      <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-[#F7F7F7] overflow-hidden">
        {currentPage === "settings" ? (
          <>
            {/* Header */}
            <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
              <button
                onClick={() => router.push("/profile")}
                className="absolute left-4 text-white"
              >
                <ChevronLeft size={24} />
              </button>
              <h1 className="text-lg font-medium">{translate("Settings")}</h1>
            </header>

            <div className="flex-1 overflow-y-auto">
              <main className="bg-white mt-0">
                <div className="divide-y divide-gray-100">
                  {/* <div className="w-full flex items-center justify-between px-6 py-5">
                    <div className="flex items-center gap-4">
                      <Bell className="w-6 h-6 text-primary-foreground" />
                      <div className="flex flex-col items-start">
                        <span className="font-medium text-lg text-primary-foreground">
                          Notifications
                        </span>
                        <span className="text-sm text-gray-500">
                          {notificationStatus}
                        </span>
                      </div>
                    </div>
                    <Switch
                      checked={notificationsEnabled}
                      disabled={isUpdatingNotifications || notificationsUnavailable}
                      onCheckedChange={handleNotificationToggle}
                      aria-label="Toggle notifications"
                    />
                  </div> */}
                  {menuItems.map((item, idx) => (
                    <button
                      key={idx}
                      onClick={item.onClick}
                      className="w-full flex items-center justify-between px-6 py-5 hover:bg-gray-50 transition-colors"
                    >
                      <div className="flex items-center gap-4">
                        <img
                          src={item.icon}
                          alt={item.label}
                          className="w-6 h-6"
                        />
                        <span className="font-medium text-lg text-primary-foreground">
                          {item.label}
                        </span>
                      </div>
                      {item.showChevron && (
                        <ChevronRight
                          size={20}
                          className="text-primary-foreground"
                        />
                      )}
                    </button>
                  ))}
                </div>
              </main>
            </div>
          </>
        ) : (
          <>
            {/* Language Selection Header */}
            <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
              <button
                onClick={() => setCurrentPage("settings")}
                className="absolute left-4 text-white"
              >
                <ChevronLeft size={24} />
              </button>
              <h1 className="text-lg font-bold">
                {translate("ChooseLanguage")}
              </h1>
            </header>

            <div className="flex-1 overflow-y-auto">
              <main className="bg-white">
                <div className="divide-y divide-gray-100">
                  {languages.map((language) => (
                    <button
                      key={language.code}
                      // onClick={() => handleLanguageSelect(language.code)}
                      className="w-full px-6 py-5 flex items-center justify-between hover:bg-gray-50 transition-colors"
                    >
                      <span className="font-bold text-lg text-primary-foreground">
                        {language.name}
                      </span>
                      {selectedLanguage === language.code && (
                        <Check
                          className="w-5 h-5 text-tertiary"
                          strokeWidth={2.5}
                        />
                      )}
                    </button>
                  ))}
                </div>
              </main>
            </div>
          </>
        )}
      </div>

      <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
        <SubNavBar activePage="Profile" />
      </div>

      <PWAInstallDialog
        isOpen={showInstallDialog}
        onClose={() => setShowInstallDialog(false)}
        onInstall={clearDeferredPrompt}
        showDoNotShowAgain={false}
        isIOS={isIOS}
        isDesktop={isDesktop}
        deferredPrompt={deferredPrompt}
      />
    </>
  );
}
