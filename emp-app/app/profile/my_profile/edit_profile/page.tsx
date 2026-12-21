"use client";

import React, {
  useEffect,
  useState,
  useCallback,
  useMemo,
  useRef,
} from "react";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { cn } from "@/lib/utils";
import { useRouter, useSearchParams } from "next/navigation";
import { toast } from "sonner";
import { InputPhone } from "@/components/ui/input-phone";
import { api } from "@/trpc/react";
import { isValidEmail } from "@/app/utils/email";
import { Button } from "@/components/ui/button";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { ChevronLeft, ChevronDown, X, ChevronRight } from "lucide-react";
import LoadingAnimation from "@/components/loadingAnimation";
import Cookies from "js-cookie";
import { profileCompleteCalculate } from "../../ProfileCompletionCalculate";
import { useTheme } from "@/app/context/ThemeContext";
import {
  OptionPickerSheet,
  type PickerOption,
} from "@/components/ui/OptionPicker";

const malaysianStates: Record<string, string[]> = {
  johor: [
    "Batu Pahat",
    "Johor Bahru",
    "Kluang",
    "Kota Tinggi",
    "Kulai",
    "Mersing",
    "Muar",
    "Pontian",
    "Segamat",
    "Tangkak",
  ],
  kedah: [
    "Baling",
    "Bandar Baharu",
    "Kota Setar",
    "Kuala Muda",
    "Kubang Pasu",
    "Kulim",
    "Langkawi",
    "Padang Terap",
    "Pendang",
    "Pokok Sena",
    "Sik",
    "Yan",
  ],
  kelantan: [
    "Bachok",
    "Gua Musang",
    "Jeli",
    "Kota Bharu",
    "Kuala Krai",
    "Machang",
    "Pasir Mas",
    "Pasir Puteh",
    "Tanah Merah",
    "Tumpat",
    "Lojing",
  ],
  melaka: ["Alor Gajah", "Jasin", "Melaka Tengah"],
  negeri_sembilan: [
    "Jelebu",
    "Jempol",
    "Kuala Pilah",
    "Port Dickson",
    "Rembau",
    "Seremban",
    "Tampin",
  ],
  pahang: [
    "Bentong",
    "Bera",
    "Cameron Highlands",
    "Jerantut",
    "Kuantan",
    "Lipis",
    "Maran",
    "Pekan",
    "Raub",
    "Rompin",
    "Temerloh",
  ],
  penang: [
    "Barat Daya",
    "Timur Laut",
    "Seberang Perai Utara",
    "Seberang Perai Tengah",
    "Seberang Perai Selatan",
  ],
  perak: [
    "Batang Padang",
    "Hilir Perak",
    "Hulu Perak",
    "Kampar",
    "Kerian",
    "Kinta",
    "Kuala Kangsar",
    "Larut, Matang dan Selama",
    "Manjung",
    "Muallim",
    "Perak Tengah",
    "Bagan Datuk",
  ],
  perlis: [
    "Kangar",
    "Arau",
    "Padang Besar",
    "Sanglang",
    "Simpang Ampat",
    "Kaki Bukit",
    "Kuala Perlis",
    "Beseri",
    "Chuping",
    "Mata Ayer",
    "Pauh",
    "Sena",
    "Bintong",
    "Kurong Anai",
    "Utan Aji",
    "Titi Tinggi",
    "Kayang",
    "Sungai Adam",
    "Timbun Tulang",
    "Telok Kacang",
    "Tambun Tulang",
    "Padang Siding",
    "Padang Pauh",
    "Oran",
    "Ngulang",
    "Kechor",
    "Guar Nangka",
    "Abi",
  ],
  sabah: [
    "Beaufort",
    "Beluran",
    "Keningau",
    "Kinabatangan",
    "Kota Belud",
    "Kota Kinabalu",
    "Kota Marudu",
    "Kuala Penyu",
    "Kudat",
    "Kunak",
    "Lahad Datu",
    "Nabawan",
    "Papar",
    "Penampang",
    "Putatan",
    "Ranau",
    "Sandakan",
    "Semporna",
    "Sipitang",
    "Tambunan",
    "Tawau",
    "Tenom",
    "Tongod",
    "Tuaran",
    "Kalabakan",
    "Pitas",
    "Telupid",
  ],
  sarawak: [
    "Asajaya",
    "Bau",
    "Belaga",
    "Betong",
    "Bintulu",
    "Dalat",
    "Daro",
    "Julau",
    "Kanowit",
    "Kapit",
    "Kuching",
    "Lawas",
    "Limbang",
    "Lubok Antu",
    "Lundu",
    "Marudi",
    "Matu",
    "Miri",
    "Mukah",
    "Samarahan",
    "Saratok",
    "Sarikei",
    "Serian",
    "Sibu",
    "Simunjan",
    "Song",
    "Sri Aman",
    "Tatau",
    "Tebedu",
    "Pakan",
    "Selangau",
    "Subis",
    "Tanjung Manis",
    "Bukit Mabong",
    "Kabong",
  ],
  selangor: [
    "Gombak",
    "Hulu Langat",
    "Hulu Selangor",
    "Klang",
    "Kuala Langat",
    "Kuala Selangor",
    "Petaling",
    "Sabak Bernam",
    "Sepang",
  ],
  terengganu: [
    "Besut",
    "Dungun",
    "Hulu Terengganu",
    "Kemaman",
    "Kuala Nerus",
    "Kuala Terengganu",
    "Marang",
    "Setiu",
  ],
  kl: [
    "Kepong",
    "Batu",
    "Wangsa Maju",
    "Segambut",
    "Titiwangsa",
    "Bukit Bintang",
    "Lembah Pantai",
    "Seputeh",
    "Bandar Tun Razak",
    "Cheras",
    "Setiawangsa",
  ],
  labuan: ["Labuan"],
  putrajaya: ["Putrajaya"],
};
const stateOptions: PickerOption[] = [
  { value: "johor", label: "Johor" },
  { value: "kedah", label: "Kedah" },
  { value: "kelantan", label: "Kelantan" },
  { value: "melaka", label: "Melaka" },
  { value: "negeri_sembilan", label: "Negeri Sembilan" },
  { value: "pahang", label: "Pahang" },
  { value: "penang", label: "Penang" },
  { value: "perak", label: "Perak" },
  { value: "perlis", label: "Perlis" },
  { value: "sabah", label: "Sabah" },
  { value: "sarawak", label: "Sarawak" },
  { value: "selangor", label: "Selangor" },
  { value: "terengganu", label: "Terengganu" },
  { value: "kl", label: "Kuala Lumpur" },
  { value: "labuan", label: "Labuan" },
  { value: "putrajaya", label: "Putrajaya" },
];

export default function EditProfileForm() {
  const router = useRouter();
  const theme = useTheme();
  const searchParams = useSearchParams();
  const accID = searchParams.get("accID") ?? Cookies.get("accountId") ?? "";
  const { translate } = useTranslation();
  const utils = api.useUtils();

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [showUnsavedDialog, setShowUnsavedDialog] = useState(false);
  const [pendingNavigation, setPendingNavigation] = useState<string | null>(
    null,
  );
  const [isDirty, setIsDirty] = useState(false);

  const [selectedGender, setSelectedGender] = useState("");
  const [selectedState, setSelectedState] = useState("");
  const [selectedDistrict, setSelectedDistrict] = useState("");
  const [genderSheetOpen, setGenderSheetOpen] = useState(false);
  const [stateSheetOpen, setStateSheetOpen] = useState(false);
  const [districtSheetOpen, setDistrictSheetOpen] = useState(false);
  const pickerHistoryRef = useRef(false);

  const [phoneNumber, setPhoneNumber] = useState("");
  const [formData, setFormData] = useState({
    name: "",
    email: "",
    birthDate: { month: "", day: "", year: "" },
  });
  const [confirmedInfo, setConfirmedInfo] = useState(false);
  const [acceptMarketing, setAcceptMarketing] = useState(false);

  const [originalValues, setOriginalValues] = useState({
    name: "",
    email: "",
    birthDate: { month: "", day: "", year: "" },
    gender: "",
    state: "",
    district: "",
    confirmedInfo: false,
    acceptMarketing: false,
  });

  const genderOptions: PickerOption[] = useMemo(
    () => [
      { value: "male", label: "Male" },
      { value: "female", label: "Female" },
      { value: "other", label: "Other" },
    ],
    [],
  );
  const districtOptions: PickerOption[] = useMemo(() => {
    if (!selectedState || !malaysianStates[selectedState]) return [];
    return malaysianStates[selectedState].map((d) => ({
      value: d.toLowerCase().replace(/\s+/g, "_"),
      label: d,
    }));
  }, [selectedState]);

  // Keep browser back navigation inside this page while a picker is open.
  useEffect(() => {
    const handlePopState = () => {
      if (!pickerHistoryRef.current) return;

      pickerHistoryRef.current = false;
      setGenderSheetOpen(false);
      setStateSheetOpen(false);
      setDistrictSheetOpen(false);
    };

    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, []);

  const openPicker = useCallback(
    (picker: "gender" | "state" | "district") => {
      if (!pickerHistoryRef.current) {
        window.history.pushState(
          { ...window.history.state, editProfilePicker: true },
          "",
          window.location.href,
        );
        pickerHistoryRef.current = true;
      }

      setGenderSheetOpen(picker === "gender");
      setStateSheetOpen(picker === "state");
      setDistrictSheetOpen(picker === "district");
    },
    [],
  );

  const closePicker = useCallback(() => {
    if (pickerHistoryRef.current) {
      window.history.back();
      return;
    }

    setGenderSheetOpen(false);
    setStateSheetOpen(false);
    setDistrictSheetOpen(false);
  }, []);

  const { data: accData, isLoading } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID, brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    { enabled: !!accID },
  );
  const profile = accData?.account;

  const { completionPercentage } = profileCompleteCalculate(profile, [
    "accName",
    "acc_gender",
    "acc_email",
    "acc_dob",
    "acc_Addresses",
  ]);
  const isProfileCompleted = completionPercentage >= 100;
  const showGenderAndLocation = !isProfileCompleted;
  const canEditDob = !profile?.acc_dob;

  const { mutate: updateLoyaltyAcc } = api.loyalty.editLoyaltyAcc.useMutation({
    onSuccess: () => {
      void utils.loyalty.getLoyaltyAcc.invalidate({
        accID,
        brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      });
      toast.success(translate("ProfileUpdatedSuccessfully"));
      setIsSubmitting(false);
      router.push("/profile");
    },
    onError: (error) => {
      let message = translate("ProfileUpdateFailed"); // fallback

      try {
        const rawMessage = error.message ?? "";
        // Find the JSON part after " - "
        const jsonStart = rawMessage.indexOf("{");
        if (jsonStart !== -1) {
          const jsonStr = rawMessage.slice(jsonStart);
          const parsed = JSON.parse(jsonStr);
          if (parsed?.message) {
            message = parsed.message;
          }
        }
      } catch (e) {
        console.error("Failed to parse error message:", e);
      }

      toast.error(message);
      setIsSubmitting(false);
    },
  });

  const { data: profileRewardsDetails } =
    api.loyalty.getLoyaltyPointsRate.useQuery(
      {
        configId: "PROFILE",
        brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      },
      {
        // Only enable the query when account is not null
        enabled: !!accID,
      },
    );

  useEffect(() => {
    if (!profile) return;
    const dob = profile.acc_dob;
    let bd = { month: "", day: "", year: "" };
    if (dob) {
      const [y, m, d] = dob.split("-");
      bd = { month: m ?? "", day: d ?? "", year: y ?? "" };
    }
    const name = profile.accName || "";
    const email = profile.acc_email || "";
    const gender = profile.acc_gender?.toLowerCase() || "";
    const ci = profile.emailVerified;
    const am = profile.consentYN;

    setFormData({ name, email, birthDate: bd });
    setPhoneNumber(profile.accPhone || "");
    setSelectedGender(gender);
    setConfirmedInfo(ci);
    setAcceptMarketing(am);

    let state = "",
      district = "";
    const addr =
      profile.acc_Addresses?.find((a: any) => a.defaul_address) ||
      profile.acc_Addresses?.[0];
    if (addr?.address) {
      const parts = addr.address.split(",").map((p: string) => p.trim());
      if (parts.length >= 2) {
        const ms = stateOptions.find(
          (o) => o.label.toLowerCase() === parts[1]?.toLowerCase(),
        );
        if (ms) {
          state = ms.value;
          setSelectedState(ms.value);
          const d = malaysianStates[ms.value]?.find(
            (dd) => dd.toLowerCase() === parts[0]?.toLowerCase(),
          );
          if (d) {
            district = d.toLowerCase().replace(/\s+/g, "_");
            setSelectedDistrict(district);
          }
        }
      }
    }
    setOriginalValues({
      name,
      email,
      birthDate: bd,
      gender,
      state,
      district,
      confirmedInfo: ci,
      acceptMarketing: am,
    });
  }, [profile]);

  const checkDirty = useCallback(() => {
    return (
      originalValues.name !== formData.name ||
      originalValues.email !== formData.email ||
      originalValues.birthDate.month !== formData.birthDate.month ||
      originalValues.birthDate.day !== formData.birthDate.day ||
      originalValues.birthDate.year !== formData.birthDate.year ||
      originalValues.gender !== selectedGender ||
      originalValues.state !== selectedState ||
      originalValues.district !== selectedDistrict ||
      originalValues.confirmedInfo !== confirmedInfo ||
      originalValues.acceptMarketing !== acceptMarketing
    );
  }, [
    originalValues,
    formData,
    selectedGender,
    selectedState,
    selectedDistrict,
    confirmedInfo,
    acceptMarketing,
  ]);

  useEffect(() => {
    setIsDirty(checkDirty());
  }, [checkDirty]);

  const getDaysInMonth = (month: string, year: string): number => {
    if (!month) return 31; // Default to 31 if no month selected
    const monthNum = parseInt(month);
    const yearNum = parseInt(year) || 2024; // Default year for leap year calc

    // February - check leap year
    if (monthNum === 2) {
      return (yearNum % 4 === 0 && yearNum % 100 !== 0) || yearNum % 400 === 0
        ? 29
        : 28;
    }

    // Months with 30 days
    if ([4, 6, 9, 11].includes(monthNum)) return 30;

    // All other months have 31 days
    return 31;
  };

  // Generate day options based on selected month and year
  const getDayOptions = (
    month: string,
    year: string,
  ): { value: string; label: string }[] => {
    const maxDays = getDaysInMonth(month, year);
    return Array.from({ length: maxDays }, (_, i) => {
      const day = String(i + 1).padStart(2, "0");
      return { value: day, label: day };
    });
  };

  const dayOptions = React.useMemo(() => {
    return getDayOptions(formData.birthDate.month, formData.birthDate.year);
  }, [formData.birthDate.month, formData.birthDate.year]);

  const getActiveField = useCallback(() => {
    if (!formData.name || formData.name.trim() === "") {
      return "name";
    }

    if (canEditDob) {
      const { month, day, year } = formData.birthDate;

      if (!month) {
        return "birthDateMonth";
      }

      if (!day) {
        return "birthDateDay";
      }

      if (!year) {
        return "birthDateYear";
      }
    }

    if (!formData.email || formData.email.trim() === "") {
      return "email";
    }

    if (!isValidEmail(formData.email)) {
      return "email";
    }

    if (showGenderAndLocation) {
      if (!selectedGender) {
        return "gender";
      }

      if (!selectedState) {
        return "state";
      }

      if (!selectedDistrict) {
        return "district";
      }
    }

    return null;
  }, [
    formData.name,
    formData.email,
    formData.birthDate,
    selectedGender,
    selectedState,
    selectedDistrict,
    showGenderAndLocation,
    canEditDob,
  ]);

  const activeField = getActiveField();

  const isFieldHighlighted = (fieldName: string) => {
    if (fieldName === "birthDate") {
      return (
        activeField === "birthDateYear" ||
        activeField === "birthDateMonth" ||
        activeField === "birthDateDay"
      );
    }
    return activeField === fieldName;
  };

  const handleSubmit = async () => {
    if (!profile) return;
    if (formData.name.trim() === "") {
      toast.error(translate("EnterName"));
      return;
    }

    if (formData.email && !isValidEmail(formData.email)) {
      toast.error(translate("ValidEmail"));
      return;
    }

    // Age validation - must be at least 13 years old
    if (canEditDob) {
      const { month, day, year } = formData.birthDate;

      if (year || month || day) {
        if (!year || !month || !day) {
          toast.error("Please complete all date of birth fields");
          return;
        }

        const birthYear = parseInt(year);
        const birthMonth = parseInt(month) - 1;
        const birthDay = parseInt(day);

        const birthDate = new Date(birthYear, birthMonth, birthDay);
        const today = new Date();

        if (
          birthDate.getFullYear() !== birthYear ||
          birthDate.getMonth() !== birthMonth ||
          birthDate.getDate() !== birthDay
        ) {
          toast.error("Please enter a valid date of birth");
          return;
        }

        if (birthDate > today) {
          toast.error("Date of birth cannot be in the future");
          return;
        }

        let age = today.getFullYear() - birthDate.getFullYear();
        const monthDiff = today.getMonth() - birthDate.getMonth();

        if (
          monthDiff < 0 ||
          (monthDiff === 0 && today.getDate() < birthDate.getDate())
        ) {
          age--;
        }

        if (age < 13) {
          toast.error("You must be at least 13 years old to register");
          return;
        }

        if (age > 120) {
          toast.error("Please enter a valid year of birth");
          return;
        }
      }
    }

    // if (showGenderAndLocation) {
    //   // if (!selectedGender) {
    //   //   toast.error("Please select your gender");
    //   //   return;
    //   // }
    //   if (selectedState && !selectedDistrict) {
    //     toast.error("Please select your district");
    //     return;
    //   }
    // }
    // if (!confirmedInfo) {
    //   toast.error(translate("ConfirmProvideInfoCheckbox"));
    //   return;
    // }

    setIsSubmitting(true);
    const { month, day, year } = formData.birthDate;
    const birthday =
      year && month && day
        ? `${year}-${month.padStart(2, "0")}-${day.padStart(2, "0")}`
        : "";

    const newAddresses = [...(profile.acc_Addresses || [])];
    if (showGenderAndLocation && selectedState && selectedDistrict) {
      const sl =
        stateOptions.find((o) => o.value === selectedState)?.label ?? "";
      const dl =
        districtOptions.find((o) => o.value === selectedDistrict)?.label ?? "";
      const idx = newAddresses.findIndex((a: any) => a.defaul_address);
      const ti = idx !== -1 ? idx : 0;
      const addr = {
        addressID: newAddresses[ti]?.addressID || "01",
        address: `${dl}, ${sl}`,
        addressName: newAddresses[ti]?.addressName || "Home",
        postcode: newAddresses[ti]?.postcode || "",
        lat: newAddresses[ti]?.lat ?? 0,
        lon: newAddresses[ti]?.lon ?? 0,
        person: newAddresses[ti]?.person || profile.accName || "",
        phone: newAddresses[ti]?.phone || phoneNumber,
        addressUnitBlock: newAddresses[ti]?.addressUnitBlock || "",
        countryCode: "MY",
        defaul_address: true,
      };
      if (newAddresses.length > 0) newAddresses[ti] = addr;
      else newAddresses.push(addr);
    }
    updateLoyaltyAcc({
      accID,
      accPhone: phoneNumber,
      accName: formData.name,
      accTier: profile.accTier ?? "",
      acc_Addresses: newAddresses,
      acc_gender: showGenderAndLocation
        ? selectedGender.toUpperCase()
        : profile.acc_gender || "",
      acc_image: profile.acc_image || "",
      acc_email: formData.email,
      acc_dob: canEditDob ? birthday : profile.acc_dob || "",
      accLastLogin: profile.accLastLogin ?? "",
      emailVerified: confirmedInfo,
      consentYN: acceptMarketing,
      accCountry: profile.accCountry ?? "",
      acc_refcode: profile.acc_refcode ?? "",
      isComplete: true,
      createdAt: profile.createdAt ?? "",
      updatedAt: new Date().toISOString(),
      storeBrand: profile.storeBrand ?? process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      referralHistory: profile.referralHistory ?? [],
      tierHistory: profile.tierHistory ?? [],
      verified: profile.verified ?? false,
      orderCount: profile.orderCount ?? 0,
      accountStatus: profile.accountStatus ?? "Active",
      lastOrderDateTime: new Date(profile.lastOrderDateTime) ?? new Date(),
      orderHistory: profile.orderHistory ?? [],
      firstOutlet: profile.firstOutlet ?? "",
      lastOutlet: profile.lastOutlet ?? "",
      segmentId: profile.segmentId ?? "",
      accIdForQr: profile.accIdForQr ?? "",
      referralStatus: profile.referralStatus ?? "",
      displayName: profile.displayName ?? "",
      isNewMember: profile.isNewMember ?? false,
    });
  };

  if (isLoading) return <LoadingAnimation />;

  const handleBack = () => {
    if (isDirty) {
      setPendingNavigation("/profile");
      setShowUnsavedDialog(true);
    } else router.push("/profile");
  };

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-[100dvh] min-h-0 bg-primary overflow-hidden select-none">
      <Dialog open={showUnsavedDialog} onOpenChange={setShowUnsavedDialog}>
        <DialogContent className="max-w-xs bg-white rounded-2xl p-6">
          <DialogHeader className="text-center" />
          <DialogTitle className="text-primary-foreground mx-auto text-center font-semibold text-xl">
            {translate("UnsavedChanges")}
          </DialogTitle>
          <p className="text-center text-gray-600 text-sm">
            {translate("UnsavedChangesDesc")}
          </p>
          <div className="flex flex-col space-y-3 mt-4">
            <Button
              variant="tertiary"
              className="w-full py-3 rounded-full font-medium"
              onClick={() => {
                setShowUnsavedDialog(false);
                handleSubmit();
              }}
              disabled={isSubmitting}
            >
              {isSubmitting ? translate("Saving") : translate("SaveChanges")}
            </Button>
            <Button
              variant="tertiary"
              className="w-full py-3 rounded-full bg-white text-gray-600 font-medium border border-gray-200"
              onClick={() => {
                setShowUnsavedDialog(false);
                if (pendingNavigation) {
                  router.push(pendingNavigation);
                  setPendingNavigation(null);
                }
              }}
            >
              {translate("LeaveAnyway")}
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
        <button onClick={handleBack} className="absolute left-4 text-white">
          <ChevronLeft size={24} />
        </button>
        <h1 className="text-lg font-medium">{translate("EditProfile")}</h1>
      </header>

      <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain scrollbar-hide [-webkit-overflow-scrolling:touch] pb-[calc(5rem+env(safe-area-inset-bottom))]">
        {!isProfileCompleted && theme?.data?.rewardsImage && (
          <div className="bg-tertiary pb-4 flex justify-center">
            <img
              src={theme.data.rewardsImage}
              alt="Rewards"
              className="h-auto object-full"
            />
          </div>
        )}

        <div className="bg-white px-6 py-6">
          <div className="space-y-5">
            {!isProfileCompleted && (
              <>
                <div className="flex flex-col gap-0.5 text-center">
                  <span className="text-primary-foreground font-bold text-3xl mb-4">
                    {translate("CompleteYourProfile")}
                  </span>
                  <span className="text-primary-foreground font-medium text-base">
                    {`Finish setting up your profile now to receive ${profileRewardsDetails?.profileConfig.rewardPoints ?? ""} points reward!`}
                  </span>
                </div>
                <div className="bg-primary rounded-2xl p-4 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50 flex flex-col gap-3 cursor-pointer active:scale-[0.98] transition-transform">
                  <div className="flex items-center justify-between">
                    <span className="text-primary-foreground font-normal">
                      {translate("Profile")} {completionPercentage}%
                    </span>
                    <div className="flex items-center gap-1.5">
                      {!isProfileCompleted && (
                        <span className="text-primary-foreground font-bold text-xs">
                          {translate("GetPoints").replace("{points}", "100")}
                        </span>
                      )}
                      <img src={theme?.data?.pointIcon} alt="Subway Logo" />
                      <ChevronRight
                        size={16}
                        className="text-primary-foreground"
                      />
                    </div>
                  </div>
                  <div className="h-2.5 w-full bg-gray-100 rounded-full overflow-hidden">
                    <div
                      className="h-full bg-gradient-to-r from-[#76D72F] to-tertiary rounded-full transition-all duration-500"
                      style={{ width: `${completionPercentage}%` }}
                    />
                  </div>
                </div>
              </>
            )}
            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Name")}*
              </Label>
              <Input
                value={formData.name}
                maxLength={50}
                onChange={(e) => {
                  const filteredValue = e.target.value.replace(
                    /[^\p{L}\s'-]/gu,
                    "",
                  );
                  setFormData({ ...formData, name: filteredValue });
                }}
                className={cn(
                  "rounded-lg py-6 bg-white border-gray-300 text-primary-foreground",
                  isFieldHighlighted("name") &&
                    "border-2 border-tertiary ring-2 ring-tertiary/20",
                )}
              />
            </div>
            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("DOB")}{" "}
              </Label>
              {canEditDob ? (
                <div className="flex gap-3">
                  <Select
                    value={formData.birthDate.month}
                    onValueChange={(v) => {
                      const maxDays = getDaysInMonth(
                        v,
                        formData.birthDate.year,
                      );
                      const currentDay = parseInt(formData.birthDate.day);

                      setFormData((p) => ({
                        ...p,
                        birthDate: {
                          ...p.birthDate,
                          month: v,
                          day:
                            currentDay && currentDay > maxDays
                              ? ""
                              : p.birthDate.day,
                        },
                      }));
                    }}
                  >
                    <SelectTrigger
                      className={cn(
                        "flex-1 rounded-lg py-6 bg-white border-gray-300",
                        isFieldHighlighted("birthDateMonth") &&
                          "border-2 border-tertiary ring-2 ring-tertiary/20",
                      )}
                    >
                      <SelectValue placeholder="Month" />
                    </SelectTrigger>
                    <SelectContent>
                      {[
                        "01",
                        "02",
                        "03",
                        "04",
                        "05",
                        "06",
                        "07",
                        "08",
                        "09",
                        "10",
                        "11",
                        "12",
                      ].map((m) => (
                        <SelectItem key={m} value={m}>
                          {
                            [
                              "Jan",
                              "Feb",
                              "Mar",
                              "Apr",
                              "May",
                              "Jun",
                              "Jul",
                              "Aug",
                              "Sep",
                              "Oct",
                              "Nov",
                              "Dec",
                            ][Number(m) - 1]
                          }
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <Select
                    key={`day-${formData.birthDate.month}-${formData.birthDate.day}`}
                    value={formData.birthDate.day || undefined}
                    onValueChange={(v) =>
                      setFormData((p) => ({
                        ...p,
                        birthDate: { ...p.birthDate, day: v },
                      }))
                    }
                  >
                    <SelectTrigger
                      className={cn(
                        "flex-1 rounded-lg py-6 bg-white border-gray-300",
                        isFieldHighlighted("birthDateDay") &&
                          "border-2 border-tertiary ring-2 ring-tertiary/20",
                      )}
                    >
                      <SelectValue placeholder="Day" />
                    </SelectTrigger>
                    <SelectContent>
                      {dayOptions.map(
                        (option: { value: string; label: string }) => (
                          <SelectItem key={option.value} value={option.value}>
                            {option.label}
                          </SelectItem>
                        ),
                      )}
                    </SelectContent>
                  </Select>
                  <Select
                    value={formData.birthDate.year}
                    onValueChange={(v) =>
                      setFormData((p) => ({
                        ...p,
                        birthDate: { ...p.birthDate, year: v },
                      }))
                    }
                  >
                    <SelectTrigger
                      className={cn(
                        "flex-1 rounded-lg py-6 bg-white border-gray-300",
                        isFieldHighlighted("birthDateYear") &&
                          "border-2 border-tertiary ring-2 ring-tertiary/20",
                      )}
                    >
                      <SelectValue placeholder="Year" />
                    </SelectTrigger>
                    <SelectContent>
                      {Array.from({ length: 100 }, (_, i) => {
                        const year = new Date().getFullYear() - i;
                        if (year <= new Date().getFullYear() - 13) {
                          return (
                            <SelectItem key={year} value={String(year)}>
                              {year}
                            </SelectItem>
                          );
                        }
                        return null;
                      })}
                    </SelectContent>
                  </Select>
                </div>
              ) : (
                <Input
                  value={
                    formData.birthDate.year
                      ? `${formData.birthDate.year}-${formData.birthDate.month}-${formData.birthDate.day}`
                      : ""
                  }
                  disabled
                  className="rounded-lg py-6 bg-gray-100 border-gray-200 text-gray-500 cursor-not-allowed"
                />
              )}
            </div>
            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("PhoneNumber")}*
              </Label>
              <Input
                type="tel"
                value={phoneNumber}
                disabled
                className="w-full h-14 px-4 border rounded-lg bg-gray-100 text-primary-foreground text-lg placeholder:text-base placeholder:font-thin placeholder:text-primary-foreground/40 cursor-not-allowed opacity-70"
              />
            </div>
            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Email")}
              </Label>
              <Input
                type="email"
                value={formData.email}
                onChange={(e) =>
                  setFormData({ ...formData, email: e.target.value })
                }
                className={cn(
                  "rounded-lg py-6 bg-white border-gray-300 text-primary-foreground",
                  isFieldHighlighted("email") &&
                    "border-2 border-tertiary ring-2 ring-tertiary/20",
                )}
              />
            </div>
            {showGenderAndLocation && (
              <>
                <div>
                  <Label className="block text-primary-foreground font-bold text-base mb-2">
                    Gender
                  </Label>
                  <Button
                    type="button"
                    variant="outline"
                    onClick={() => openPicker("gender")}
                    className={cn(
                      "w-full flex items-center justify-between bg-white rounded-xl px-4 py-3.5 h-auto hover:bg-white",
                      isFieldHighlighted("gender")
                        ? "border-2 border-tertiary ring-2 ring-tertiary/20"
                        : "border border-gray-300",
                    )}
                  >
                    <span
                      className={
                        selectedGender
                          ? "text-primary-foreground font-medium"
                          : "text-gray-400"
                      }
                    >
                      {genderOptions.find((o) => o.value === selectedGender)
                        ?.label ?? "Choose your gender"}
                    </span>
                    <ChevronDown size={20} />
                  </Button>
                </div>
                <div>
                  <Label className="block text-primary-foreground font-bold text-base mb-2">
                    Where do you live?
                  </Label>
                  <div className="space-y-3">
                    <Button
                      type="button"
                      variant="outline"
                      onClick={() => {
                        setSelectedDistrict("");
                        openPicker("state");
                      }}
                      className={cn(
                        "w-full flex items-center justify-between bg-white rounded-xl px-4 py-3.5 h-auto hover:bg-white",
                        isFieldHighlighted("state")
                          ? "border-2 border-tertiary ring-2 ring-tertiary/20"
                          : "border border-gray-300",
                      )}
                    >
                      <span
                        className={
                          selectedState
                            ? "text-primary-foreground font-medium"
                            : "text-gray-400"
                        }
                      >
                        {stateOptions.find((o) => o.value === selectedState)
                          ?.label ?? "State"}
                      </span>
                      <ChevronDown size={20} />
                    </Button>
                    <Button
                      type="button"
                      variant="outline"
                      disabled={!selectedState}
                      onClick={() => {
                        if (selectedState) openPicker("district");
                      }}
                      className={cn(
                        "w-full flex items-center justify-between bg-white rounded-xl px-4 py-3.5 h-auto hover:bg-white disabled:opacity-50 disabled:cursor-not-allowed",
                        isFieldHighlighted("district")
                          ? "border-2 border-tertiary ring-2 ring-tertiary/20"
                          : "border border-gray-300",
                      )}
                    >
                      <span
                        className={
                          selectedDistrict
                            ? "text-primary-foreground font-medium"
                            : "text-gray-400"
                        }
                      >
                        {districtOptions.find(
                          (o) => o.value === selectedDistrict,
                        )?.label ?? "District"}
                      </span>
                      <ChevronDown size={20} />
                    </Button>
                  </div>
                </div>
              </>
            )}
            {/* <div className="space-y-4 pt-4">
              <div className="flex items-start gap-3">
                <div
                  className={cn(
                    "flex-shrink-0 w-6 h-6 rounded-full border-2 flex items-center justify-center cursor-pointer transition-all mt-0.5",
                    confirmedInfo
                      ? "bg-tertiary border-tertiary"
                      : "border-gray-300 bg-white",
                  )}
                  onClick={() => setConfirmedInfo(!confirmedInfo)}
                >
                  {confirmedInfo && (
                    <svg width="12" height="12" viewBox="0 0 12 12" fill="none">
                      <path
                        d="M2 6L5 9L10 3"
                        stroke="white"
                        strokeWidth="2"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                      />
                    </svg>
                  )}
                </div>
                <label
                  className="text-sm font-medium text-gray-700 cursor-pointer"
                  onClick={() => setConfirmedInfo(!confirmedInfo)}
                >
                  {translate("ConfirmInfo")}
                </label>
              </div>
              <div className="flex items-start gap-3">
                <div
                  className={cn(
                    "flex-shrink-0 w-6 h-6 rounded-full border-2 flex items-center justify-center cursor-pointer transition-all mt-0.5",
                    acceptMarketing
                      ? "bg-tertiary border-tertiary"
                      : "border-gray-300 bg-white",
                  )}
                  onClick={() => setAcceptMarketing(!acceptMarketing)}
                >
                  {acceptMarketing && (
                    <svg width="12" height="12" viewBox="0 0 12 12" fill="none">
                      <path
                        d="M2 6L5 9L10 3"
                        stroke="white"
                        strokeWidth="2"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                      />
                    </svg>
                  )}
                </div>
                <label
                  className="text-sm font-medium text-gray-700 cursor-pointer"
                  onClick={() => setAcceptMarketing(!acceptMarketing)}
                >
                  {translate("ReceivedNewsletter")}
                </label>
              </div>
            </div> */}
            <div className="pt-4">
              <Button
                variant="default"
                type="submit"
                disabled={isSubmitting}
                className="w-full font-semibold text-xl py-7 rounded-full"
                onClick={handleSubmit}
              >
                {isSubmitting ? translate("Saving") : translate("Save")}
              </Button>
            </div>
          </div>
        </div>
      </div>
      <OptionPickerSheet
        isOpen={genderSheetOpen}
        onClose={closePicker}
        title="Select Gender"
        options={genderOptions}
        selectedValue={selectedGender}
        onSelect={setSelectedGender}
      />
      <OptionPickerSheet
        isOpen={stateSheetOpen}
        onClose={closePicker}
        title="Select State"
        options={stateOptions}
        selectedValue={selectedState}
        onSelect={setSelectedState}
      />
      <OptionPickerSheet
        isOpen={districtSheetOpen}
        onClose={closePicker}
        title="Select District"
        options={districtOptions}
        selectedValue={selectedDistrict}
        onSelect={setSelectedDistrict}
      />
    </div>
  );
}
