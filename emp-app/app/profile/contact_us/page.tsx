"use client";

import React, { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import Cookies from "js-cookie";
import { ChevronLeft, ChevronDown, X, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Label } from "@/components/ui/label";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import SubNavBar from "@/app/SubNavBar";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useAppContext } from "@/app/context/AppContext";
import { isValidEmail } from "@/app/utils/email";
import { api } from "@/trpc/react";
import { cn } from "@/lib/utils";
import {
  OptionPickerSheet,
  type PickerOption,
} from "@/components/ui/OptionPicker";

const EMPTY_FORM = {
  name: "",
  email: "",
  contactNumber: "",
  categoryId: "",
  subject: "",
  message: "",
};

export default function ContactUsPage() {
  const router = useRouter();
  const { translate } = useTranslation();
  const { phoneNumber } = useAppContext();
  const authCookies = Cookies.get("accountId");
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";

  const [formData, setFormData] = useState(EMPTY_FORM);
  const [categorySheetOpen, setCategorySheetOpen] = useState(false);

  const { data: categoryResponse, isLoading: isCategoryLoading } =
    api.get.getContactUsCategories.useQuery(
      { storeBrand },
      { enabled: !!storeBrand },
    );
  const categories = categoryResponse?.categories ?? [];

  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: authCookies ?? "", brandId: storeBrand },
    { enabled: !!authCookies },
  );

  useEffect(() => {
    const account = accData?.account;
    if (!account) return;
    const accountPhone = phoneNumber ?? account.accPhone ?? "";
    setFormData((prev) => ({
      ...prev,
      name: prev.name || account.accName || "",
      email: prev.email || account.acc_email || "",
      contactNumber: prev.contactNumber || accountPhone,
    }));
  }, [accData, phoneNumber]);

  const { mutate: submitContactUs, isPending } =
    api.post.submitContactUs.useMutation({
      onSuccess: (response) => {
        if (
          response &&
          typeof response === "object" &&
          "success" in response &&
          response.success === false
        ) {
          const message =
            "message" in response && typeof response.message === "string"
              ? response.message
              : translate("ContactUsSubmitFailed");
          toast.error(message);
          return;
        }
        toast.success(translate("ContactUsSubmitted"));
        setFormData(EMPTY_FORM);
        router.push("/profile");
      },
      onError: (error) => {
        console.error("Failed to submit contact us enquiry:", error);
        toast.error(translate("ContactUsSubmitFailed"));
      },
    });

  const handleChange = (field: keyof typeof EMPTY_FORM, value: string) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
  };

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();

    const isFormIncomplete =
      formData.name.trim() === "" ||
      formData.email.trim() === "" ||
      formData.subject.trim() === "" ||
      formData.message.trim() === "";

    if (isFormIncomplete) {
      toast.error(translate("PleaseFillInRequiredFields"));
      return;
    }

    if (!isValidEmail(formData.email.trim())) {
      toast.error(translate("ValidEmail"));
      return;
    }

    submitContactUs({
      name: formData.name.trim(),
      email: formData.email.trim(),
      contactNumber: formData.contactNumber.trim(),
      ...(formData.categoryId
        ? { categoryId: Number(formData.categoryId) }
        : {}),
      subject: formData.subject.trim(),
      message: formData.message.trim(),
      brandId: storeBrand,
      loyaltyAccountId: authCookies ?? "",
      extraFields: {},
    });
  };

  const categoryOptions: PickerOption[] = categories
    .filter((category) => category.isActive === "Y")
    .sort((a, b) => a.sequence - b.sequence)
    .map((category) => ({
      value: String(category.id),
      label: category.categoryName,
    }));

  const categoryLabel =
    categoryOptions.find((o) => o.value === formData.categoryId)?.label ?? "";

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-primary overflow-hidden">

        <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
        <button
          onClick={() => router.push("/profile")}
          className="absolute left-4 text-white"
          aria-label={translate("ContactUs")}
        >
          <ChevronLeft size={24} />
        </button>
        <h1 className="text-lg font-medium">{translate("ContactUs")}</h1>
      </header>

      <div className="flex-1 overflow-y-auto scrollbar-hide pb-28">
        <div className="bg-white px-6 py-6">
          <div className="flex flex-col gap-0.5 text-center mb-6">
            <span className="text-primary-foreground font-bold text-3xl mb-2">
              {translate("GetInTouch")}
            </span>
            <span className="text-primary-foreground font-medium text-base">
              Contact us if you have any enquiries and we will respond as soon as we can.
            </span>
          </div>

          <form onSubmit={handleSubmit} className="space-y-5">
            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Name")}*
              </Label>
              <Input
                value={formData.name}
                maxLength={50}
                onChange={(e) => handleChange("name", e.target.value)}
                placeholder="Enter your name"
                className="rounded-lg py-6 bg-white border-gray-300 text-primary-foreground"
              />
            </div>

            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Email")}*
              </Label>
              <Input
                type="email"
                value={formData.email}
                maxLength={100}
                onChange={(e) => handleChange("email", e.target.value)}
                placeholder="Enter your email address"
                className="rounded-lg py-6 bg-white border-gray-300 text-primary-foreground"
              />
            </div>

            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("ContactNumber")}
              </Label>
              <Input
                type="tel"
                inputMode="tel"
                value={formData.contactNumber}
                maxLength={15}
                onChange={(e) =>
                  handleChange(
                    "contactNumber",
                    e.target.value.replace(/[^\d+\-\s]/g, ""),
                  )
                }
                placeholder="Enter your contact number"
                className="rounded-lg py-6 bg-white border-gray-300 text-primary-foreground"
              />
            </div>

            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Category")}
              </Label>
              <Button
                type="button"
                variant="outline"
                onClick={() => setCategorySheetOpen(true)}
                className="w-full flex items-center justify-between bg-white rounded-xl px-4 py-3.5 h-auto hover:bg-white border border-gray-300"
              >
                <span
                  className={
                    formData.categoryId
                      ? "text-primary-foreground font-medium"
                      : "text-gray-400"
                  }
                >
                  {categoryLabel || "Please select a category"}
                </span>
                <ChevronDown size={20} />
              </Button>
            </div>

            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Subject")}*
              </Label>
              <Input
                value={formData.subject}
                maxLength={100}
                onChange={(e) => handleChange("subject", e.target.value)}
                placeholder="Enter your subject"
                className="rounded-lg py-6 bg-white border-gray-300 text-primary-foreground"
              />
            </div>

            <div>
              <Label className="block text-primary-foreground font-bold text-base mb-2">
                {translate("Message")}*
              </Label>
              <textarea
                value={formData.message}
                onChange={(e) => handleChange("message", e.target.value)}
                rows={5}
                maxLength={500}
                placeholder="Enter your message"
                className="w-full border border-gray-300 bg-white rounded-lg p-3 text-sm text-primary-foreground focus:outline-none focus:border-tertiary resize-none"
              />
              <div className="text-right text-sm text-primary-foreground/70 mr-2">
                {formData.message.length}/500
              </div>
            </div>

            <div className="pt-4">
              <Button
                type="submit"
                variant="default"
                disabled={isPending}
                className="w-full py-7 rounded-full text-xl font-semibold"
              >
                {isPending ? (
                  <>
                    <Loader2 className="w-5 h-5 animate-spin mr-2" />
                    {translate("SendingMessage")}
                  </>
                ) : (
                  translate("SendMessage")
                )}
              </Button>
            </div>
          </form>
        </div>
      </div>

      <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
        <SubNavBar activePage="Profile" />
      </div>

      <OptionPickerSheet
        isOpen={categorySheetOpen}
        onClose={() => setCategorySheetOpen(false)}
        title="Select Category"
        options={categoryOptions}
        selectedValue={formData.categoryId}
        onSelect={(v) => handleChange("categoryId", v)}
        confirmText={isCategoryLoading ? "Loading..." : "Confirm"}
      />
    </div>
  );
}
