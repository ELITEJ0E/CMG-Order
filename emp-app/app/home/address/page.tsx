"use client";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import React, { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { ChevronLeft, Plus, SquarePen } from "lucide-react";
import AppContext, { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import Cookies from "js-cookie";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import { set } from "date-fns";
import { useTheme } from "@/app/context/ThemeContext";

interface Address {
  addressID: string;
  address: string;
  addressName: string;
  postcode: string;
  lat: number;
  lon: number;
  person: string;
  phone: string;
  addressUnitBlock: string;
  countryCode: string;
  defaul_address?: boolean;
}

export default function Page() {
  const theme = useTheme();
  const router = useRouter();
  const {
    setOrderType,
    setSelectedDeliveryAddress,
    setReturnUrl,
    setPhoneNumber,
    setCart,
    setVoucherDiscount,
    setSelectedVouchers,
    setOrderTypeMenuPricing,
  } = useAppContext();
  const account = Cookies.get("accountId");
  const { translate } = useTranslation();
  const [isShowDialog, setIsShowDialog] = useState(false);
  const [selectedAddressForDialog, setSelectedAddressForDialog] =
    useState<Address | null>(null);
  const { selectedDeliveryAddress } = useAppContext();

  const { data, isLoading, error, refetch } =
    api.loyalty.getLoyaltyAddress.useQuery({
      accID: account ?? "",
    });

  const addresses = data?.account ?? [];

  useEffect(() => {
    refetch();
  });

  const AddressCard = ({ address }: { address: Address }) => {
    const handleEditClick = () => {
      const params = new URLSearchParams();
      params.append("addressId", address.addressID);
      params.append("addressName", address.addressName);
      params.append("phone", address.phone);
      params.append("person", address.person);
      params.append("address", address.address);
      params.append("postcode", address.postcode);
      params.append("lat", address.lat.toString());
      params.append("lon", address.lon.toString());
      params.append("addressUnitBlock", address.addressUnitBlock);
      params.append("countryCode", address.countryCode);
      setReturnUrl("/home/address");
      // Navigate to edit page with query parameters
      router.push(`/profile/address/edit_address?${params.toString()}`);
    };

    const handleChecking = (address: Address) => {
      if (
        selectedDeliveryAddress &&
        selectedDeliveryAddress?.addressID !== address.addressID
      ) {
        setSelectedAddressForDialog(address); // store the clicked address
        setIsShowDialog(true);
      } else {
        setOrderType("delivery");
        setOrderTypeMenuPricing("delivery");
        setPhoneNumber(address.phone);
        setSelectedDeliveryAddress(address);
        router.replace("/menu/delivery");
      }
    };

    const handleSelectAddress = (address: Address) => {
      setCart([]);
      setIsShowDialog(false);
      setOrderType("delivery");
      setOrderTypeMenuPricing("delivery");
      setPhoneNumber(address.phone);
      setSelectedDeliveryAddress(address);
      setVoucherDiscount(0);
      setSelectedVouchers([]);
      router.push("/menu/delivery");
    };

    return (
      <div className="bg-gray-100 border border-gray-300 p-4 rounded-xl mb-3 mx-4">
        <div className="flex gap-3">
          <div
            className="flex-1 min-w-0 cursor-pointer"
            onClick={() => handleChecking(address)}
          >
            <h3 className="font-semibold text-primary text-base truncate">
              {address.addressName}
            </h3>
            <p className="text-primary text-base truncate">{address.person}</p>
            <div className="flex flex-row gap-1 items-center">
              <img
                src="/images/AddressPhone.svg"
                alt="phone"
                className="w-5 flex-shrink-0"
              />
              <p className="text-primary text-base truncate">
                {`(${address.countryCode}) ${address.phone}`}
              </p>
            </div>
            {address.addressUnitBlock && (
              <p className="text-primary font-normal text-base break-words">
                {translate("UnitNo")} {address.addressUnitBlock}
              </p>
            )}
            <p className="text-primary font-normal text-base break-words">
              {address.address}
            </p>
          </div>

          <SquarePen
            className="text-primary w-6 h-6 cursor-pointer flex-shrink-0 self-start"
            onClick={handleEditClick} // Updated to use the new handler
          />
        </div>
        <Dialog open={isShowDialog} onOpenChange={setIsShowDialog}>
          <DialogContent className="max-w-xs bg-white rounded-[32px]">
            <DialogHeader className="text-center">
              <DialogTitle>
                <img
                  src="/images/YellowExclamationMark.svg"
                  className="w-auto h-auto mx-auto"
                  alt="YellowExclamationMark"
                />
              </DialogTitle>
            </DialogHeader>
            <div className="text-primary mx-auto text-center font-bold text-2xl">
              Your cart will be cleared, are you sure you want to continue?
            </div>
            <div className="flex flex-row gap-3 mt-4">
              <Button
                className="w-full h-12 rounded-full text-primary bg-secondary border border-secondary"
                onClick={() => setIsShowDialog(false)}
              >
                No
              </Button>
              <Button
                className="w-full h-12 rounded-full text-secondary bg-primary border border-secondary"
                onClick={() => {
                  if (selectedAddressForDialog) {
                    handleSelectAddress(selectedAddressForDialog);
                  }
                }}
              >
                Yes
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </div>
    );
  };

  // Loading state
  if (isLoading) {
    return (
      <div className="flex flex-col mx-auto w-full bg-white max-w-md h-screen">
        <NavbarHeader title={translate("Addresses")} />
        <div className="flex items-center justify-center h-full">
          <div className="animate-pulse space-y-4 w-full px-4">
            {[1, 2, 3].map((i) => (
              <div key={i} className="h-32 bg-gray-200 rounded-xl" />
            ))}
          </div>
        </div>
      </div>
    );
  }

  // Error state
  if (error) {
    return (
      <div className="flex flex-col mx-auto w-full bg-white max-w-md h-screen">
        <NavbarHeader title={translate("Addresses")} />
        <div className="flex flex-col items-center justify-center h-full px-6">
          <p className="text-red-500 text-center mb-4">
            Unable to load addresses. Please try again later.
          </p>
          <Button
            variant="secondary"
            onClick={() => window.location.reload()}
            className="w-full h-14 bg-secondary text-lg text-primary rounded-full font-semibold"
          >
            Retry
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="flex flex-col mx-auto w-full bg-white max-w-md min-h-screen">
      <div className="sticky shadow-lg top-0 z-50 bg-secondary text-primary p-4 flex items-center min-h-16 justify-between">
        <ChevronLeft
          className="w-6 h-6 cursor-pointer"
          onClick={() => router.back()}
        />
        <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
          {translate("Addresses")}
        </h1>
      </div>
      {addresses.length > 0 ? (
        // Saved Addresses View
        <div className="flex flex-col mt-4">
          <p className="text-primary text-lg font-medium px-4 mb-3">
            {translate("SavedAddress")}
          </p>
          {addresses.map((address) => (
            <AddressCard key={address.addressID} address={address} />
          ))}
        </div>
      ) : (
        // Empty State View
        <div className="flex flex-col items-center justify-center px-6 mt-20">
          <div className="mb-10">
            <img
              src={theme.data?.deliveryIcon ?? "/images/AddressMotor.svg"}
              alt="No addresses"
              className="w-[257px] h-[182px] object-contain"
            />
          </div>
          <div className="text-center">
            <h2 className="text-primary text-3xl font-bold mb-4">Oppss!</h2>
            <p className="text-primary text-base font-normal">
              {translate("NoSavedAddress")}
            </p>
          </div>
        </div>
      )}

      {/* Add New Address Button */}
      <div className="flex items-center justify-center pb-6 px-4 mt-4 bg-white">
        <Button
          variant="secondary"
          onClick={() => {
            if (!account) {
              toast.error(translate("LoginToAddAddress"));
              router.push("../signup");
            } else {
              setReturnUrl("/home/address");
              router.push("/profile/address/new_address");
            }
          }}
          className="w-full h-14 bg-secondary text-lg text-primary rounded-full font-semibold"
        >
          <Plus className="mr-2" style={{ width: "24px", height: "24px" }} />
          {translate("AddNewAddress")}
        </Button>
      </div>
    </div>
  );
}
