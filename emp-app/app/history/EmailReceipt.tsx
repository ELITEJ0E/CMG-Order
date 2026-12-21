import React, { useEffect, useState } from "react";
import { Sheet, SheetContent, SheetTrigger } from "@/components/ui/sheet";
import { ChevronLeft } from "lucide-react";
import { Checkbox } from "@/components/ui/checkbox";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import { useAppContext } from "../context/AppContext";
import { isValidEmail } from "@/app/utils/email";
import Cookies from "js-cookie";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useTranslation } from "../context/LanguageContext/useTranslation";

interface EmailReceiptProps {
  isOpen: boolean;
  sessionId: string;
  onClose: () => void;
}

const EmailReceipt = ({ isOpen, onClose, sessionId }: EmailReceiptProps) => {
  const [email, setEmail] = useState("");
  const [confirmedInfo, setConfirmedInfo] = React.useState(false);
  const [acceptMarketing, setAcceptMarketing] = React.useState(false);
  const account = Cookies.get("accountId");
  const [emailAddress, setEmailAddress] = React.useState("");
  const { translate } = useTranslation();
  const utils = api.useUtils();

  const handleSubmit = () => {
    // Handle email submission logic here

    if (email === "") {
      toast.error(translate("ValidEmail"));
      return;
    }

    if (!isValidEmail(email)) {
      toast.error(translate("ValidEmail"));
      return;
    }

    if (confirmedInfo == false) {
      toast.error(translate("ConfirmProvideInfoCheckbox"));
      return;
    }

    if (profile?.acc_email) {
      const emailReceipt = {
        sessionId: profile.accID,
        email: email,
      };
      sendEmailReceipt(emailReceipt);
    } else {
      const processedAddresses =
        profile?.acc_Addresses?.map((addr: Address) => ({
          addressID: addr.addressID || "NaN",
          address: addr.address || "",
          addressName: addr.addressName || "",
          postcode: addr.postcode || "",
          lat: addr.lat || 0,
          lon: addr.lon || 0,
          person: addr.person || "",
          phone: addr.phone || "",
          addressUnitBlock: addr.addressUnitBlock || "",
          countryCode: addr.countryCode || "MY",
          defaul_address: addr.defaul_address || false,
        })) || [];

      const updatedData = {
        accID: profile?.accID ?? "",
        accPhone: profile?.accPhone ?? "",
        accName: profile?.accName ?? "User",
        accTier: profile?.accTier ?? "0",
        acc_Addresses: processedAddresses ?? "",
        acc_wallet: [], // Explicitly empty
        acc_gender: profile?.acc_gender ?? "",
        acc_email: emailAddress ?? "",
        acc_dob: profile?.acc_dob ?? "",
        acc_value: [], // Explicitly empty
        acc_image: profile?.acc_image ?? "",
        accLastLogin: profile?.accLastLogin ?? "",
        emailVerified: confirmedInfo ?? false,
        consentYN: acceptMarketing ?? false,
        accCountry: profile?.accCountry ?? "",
        acc_refcode: profile?.acc_refcode ?? "",
        isComplete: profile?.isComplete ?? false,
        createdAt: profile?.createdAt ?? "",
        updatedAt: new Date().toISOString(),
        storeBrand: profile?.storeBrand ?? "",
        tierHistory: [], // Explicitly empty
        verified: profile?.verified ?? false,
        orderCount: profile?.orderCount ?? 0,
        referralHistory: profile?.referralHistory ?? [],
        accountStatus: profile?.accountStatus ?? "",
        lastOrderDateTime: new Date(profile?.lastOrderDateTime ?? new Date()),
        orderHistory: profile?.orderHistory ?? [],
        firstOutlet: profile?.firstOutlet ?? "",
        lastOutlet: profile?.lastOutlet ?? "",
        segmentId: profile?.segmentId ?? "",
        accIdForQr: profile?.accIdForQr ?? "",
        referralStatus: profile?.referralStatus ?? "",
        displayName: profile?.displayName ?? "",
        isNewMember: profile?.isNewMember ?? false,
      };
      updateLoyaltyAcc(updatedData);
    }
  };

  const router = useRouter();

  const { mutate: sendEmailReceipt } = api.post.submitEmailInvoice.useMutation({
    onSuccess: (data) => {
      if (data) {
        toast.success(translate("EmailSentSuccess"));
        setConfirmedInfo(false);
        setAcceptMarketing(false);
        setEmail("");
        refetchLoyaltyAcc();
        onClose();
        return;
      }
      toast.error(translate("EmailSentFailed"));
      return;
    },
  });

  const { data: accData, refetch: refetchLoyaltyAcc } =
    api.loyalty.getLoyaltyAcc.useQuery(
      { accID: account ?? "", brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
      {
        // Only enable the query when account is not null
        enabled: !!account,
        // // Provide a default value if no data is fetched
        // placeholderData: {
        //   account: {
        //     accName: "User",
        //     accPhone: "",
        //     acc_wallet: [{ walletValue: 0 }],
        //     acc_value: [{ pointsValue: 0 }],
        //   },
        // },
      },
    );

  const { mutate: updateLoyaltyAcc } = api.loyalty.editLoyaltyAcc.useMutation({
    onSuccess: () => {
      // Invalidate the specific query to force a refetch
      const emailReceipt = {
        sessionId: profile?.accID ?? "",
        email: email,
      };
      if (profile?.emailVerified === true) {
        sendEmailReceipt(emailReceipt);
      }
    },
    onError: (error) => {
      console.error("Error updating profile:", error);
      toast.error(translate("FailedUpdateReceiveOfferStatus"));
    },
  });

  //  const { mutate: sendVerification } = api.loyalty.sendVerification.useMutation(
  //     {
  //       onSuccess: (data) => {
  //         if (data.verification.message === "success") {
  //           setShowEnterNameDialog(false);
  //         }
  //       },
  //       onError: () => {
  //         toast.error(
  //           "Send Email for Verification Failed! Please try again later",
  //         );
  //       },
  //     },
  //   )

  const profile = accData?.account;

  // const updatedData = {
  //   accID: profile.acc,
  //   accPhone: profile.accPhone,
  //   accName: formData.name,
  //   accTier: profile.accTier || "0",
  //   acc_Addresses: processedAddresses,
  //   acc_wallet: [], // Explicitly empty
  //   acc_gender: gender.toUpperCase(),
  //   acc_email: formData.email,
  //   acc_dob: birthday,
  //   acc_value: [], // Explicitly empty
  //   accLastLogin: new Date().toISOString(),
  // };

  useEffect(() => {
    // Check if profile.acc_email exists and is valid
    setConfirmedInfo(profile?.emailVerified ?? false);
    setAcceptMarketing(profile?.consentYN ?? false);
    setEmail(profile?.acc_email ?? "");
  }, [profile]);

  useEffect(() => {
    if (profile?.acc_email === "" || profile?.acc_email === null) {
      setEmailAddress(email);
    }
  }, [email]);

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent side="right" className="w-full p-0 bg-white overflow-auto">
        <div className="sticky top-0 z-50 bg-secondary text-primary p-4 flex items-center min-h-16 justify-between">
          <SheetTrigger asChild>
            <Button
              variant={"default"}
              className="w-8 h-8 p-0 bg-secondary"
              type="button"
            >
              {/* <ChevronLeft className="text-secondary " /> */}
              <img src="/images/LeftIcon.svg" alt="left" className="" />
            </Button>
          </SheetTrigger>
          <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold">
            {translate("Email")}
          </h1>
        </div>

        <div className="flex flex-col p-6 h-full">
          <div className="flex justify-center mb-6">
            <div className="flex items-center justify-center">
              <img
                src="/images/EmailLogo.svg"
                alt="Email illustration"
                className="w-full h-full"
              />
            </div>
          </div>

          <div className="text-center mb-8">
            <h2 className="text-2xl font-semibold text-primary mb-2">
              {translate("EmailReceipt")}
            </h2>
            <p className="text-primary text-sm w-72 pl-7">
              {translate("EnterEmailForReceipt")}
            </p>
          </div>

          <div className="mb-6">
            <label className="block text-sm font-medium text-primary mb-2">
              {translate("Email")}
            </label>
            <input
              type="email"
              required
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder={translate("Email")}
              className="w-full p-3 border border-gray-200 rounded-lg focus:outline-none focus:border-secondary text-primary"
            />
            {profile?.acc_email === "" && (
              <div className="text-xs text-primary mt-1 text-left w-72">
                * {translate("AutoSaveEmail")}
              </div>
            )}
          </div>
          <div className="space-y-4 mb-8">
            {profile?.emailVerified === false && (
              <div className="flex items-start space-x-2">
                <Checkbox
                  id="confirm"
                  checked={confirmedInfo}
                  onCheckedChange={(checked) =>
                    setConfirmedInfo(checked as boolean)
                  }
                  required
                  className="mt-1 border-gray-300  "
                />
                <label
                  htmlFor="confirm"
                  className="text-sm font-normal text-primary"
                >
                  {translate("ConfirmInfo")}
                </label>
              </div>
            )}

            {profile?.consentYN === false && (
              <div className="flex items-start space-x-2">
                <Checkbox
                  id="marketing"
                  checked={acceptMarketing}
                  onCheckedChange={(checked) =>
                    setAcceptMarketing(checked as boolean)
                  }
                  required
                  className="mt-1 border-gray-300"
                />
                <label
                  htmlFor="marketing"
                  className="text-sm font-normal text-primary"
                >
                  {translate("ReceivedNewsletter")}
                </label>
              </div>
            )}
          </div>

          <div className="text-xs text-primary mb-6 text-left w-72">
            {translate("AgreeDesc")}{" "}
            <a href="#" className="text-quaternary-foreground underline">
              {translate("TermsOfService")}
            </a>{" "}
            {translate("And")}{" "}
            <a href="#" className="text-quaternary-foreground underline">
              {translate("PrivacyPolicy")}
            </a>
          </div>
          <div className="flex justify-center flex-grow mt-10">
            <Button
              variant={"default"}
              type="submit"
              onClick={handleSubmit}
              className="w-full h-14 rounded-full font-medium text-lg mb-4"
            >
              {translate("Confirm")}
            </Button>
          </div>
        </div>
        {/* <Dialog
          open={showEnterNameDialog}
          onOpenChange={setShowEnterNameDialog}
        >
          <DialogContent className="max-w-xs bg-white rounded-[32px]">
            <DialogHeader className="text-center">
              <img
                src="/images/YellowExclamationMark.svg"
                alt="No username"
                className="w-auto h-auto mx-auto"
              />
            </DialogHeader>
            <div className="text-primary mx-auto text-center font-bold text-2xl">
              Oops!
            </div>
            <div className="text-primary mx-auto text-center">
              Please fill in your name before proceeding.
            </div>
            <div className="flex flex-col">
              <label className="text-primary font-bold text-base mb-1">
                Name
              </label>
              <input
                type="text"
                name="fullName"
                value={name}
                onChange={(e) => setName(e.target.value)}
                required
                className="w-full p-3 border border-gray-200 rounded-lg focus:outline-none focus:border-[#C69749] text-[#003828] bg-gray-100"
                placeholder="Full Name (As per IC)"
              />
            </div>
            <div className="flex justify-center items-end flex-grow">
              <Button
                className="w-full h-12 rounded-full text-primary bg-secondary border border-secondary"
                onClick={handleSaveEmail}
              >
                Ok
              </Button>
            </div>
          </DialogContent>
        </Dialog> */}
      </SheetContent>
    </Sheet>
  );
};

export default EmailReceipt;
