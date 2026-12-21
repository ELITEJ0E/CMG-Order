import React, { useState } from "react";
import { useRouter } from "next/navigation";
import { useAppContext } from "../context/AppContext";
import { api } from "@/trpc/react";
import { Button } from "@/components/ui/button";
import { ChevronLeft, Plus } from "lucide-react";
import { Sheet, SheetContent, SheetTrigger } from "@/components/ui/sheet";
import { toast } from "sonner";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
// import { AddNewAddressSheet } from "./AddNewAddressSheet";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";

export function SelectAddressSheet(props: {
  open: boolean;
  onClose: () => void;
  param?: string;
}) {
  const router = useRouter();
  const {
    setOrderType,
    setSelectedDeliveryAddress,
    returnUrl,
    selectedDeliveryAddress,
    setPhoneNumber,
    setCart,
    cart,
    setVoucherDiscount,
    setSelectedVouchers,
    setOrderTypeMenuPricing,
  } = useAppContext();
  // const [showAddAddressSheet, setShowAddAddressSheet] = useState(false);
  const account = Cookies.get("accountId");
  const { translate } = useTranslation();
  const [isShowDialog, setIsShowDialog] = useState(false);
  const [selectedAddressForDialog, setSelectedAddressForDialog] =
    useState<Address | null>(null);

  const { data, isLoading, error } =
    api.loyalty.getLoyaltyAddress.useQuery({
      accID: account ?? "",
    });

  const addresses = data?.account ?? [];

  const AddressCard = ({ address }: { address: Address }) => {
    // const handleEditClick = () => {
    //   const params = new URLSearchParams();
    //   params.append("addressId", address.addressID);
    //   params.append("addressName", address.addressName);
    //   params.append("phone", address.phone);
    //   params.append("person", address.person);
    //   params.append("address", address.address);
    //   params.append("lat", address.lat.toString());
    //   params.append("lon", address.lon.toString());
    //   params.append("addressUnitBlock", address.addressUnitBlock);
    //   params.append("countryCode", address.countryCode);

    //   // Navigate to edit page with query parameters
    //   router.push(`/profile/address/edit_address?${params.toString()}`);
    // };

    const handleChecking = (address: Address) => {
      if (
        selectedDeliveryAddress &&
        selectedDeliveryAddress?.addressID !== address.addressID
      ) {
        setSelectedAddressForDialog(address); // store the clicked address
        setIsShowDialog(true);
      } else {
        setIsShowDialog(false);
        setOrderType("delivery");
        setOrderTypeMenuPricing("delivery");
        setPhoneNumber(address.phone);
        setSelectedDeliveryAddress(address);
        router.push("/menu/delivery");
      }
    };

    const handleSelectAddress = (address: Address) => {
      setCart([]);
      setIsShowDialog(false);
      setOrderType("delivery");
      setOrderTypeMenuPricing("delivery");
      setPhoneNumber(address.phone);
      setSelectedDeliveryAddress(address);
      setSelectedVouchers([]);
      setVoucherDiscount(0);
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
      <Sheet>
        <SheetContent>
          <div className="flex flex-col mx-auto w-full bg-white max-w-md h-screen">
            <div className="bg-primary text-secondary p-4 flex items-center justify-between">
              <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
                {translate("Addresses")}
              </h1>
            </div>
            <div className="flex items-center justify-center h-full">
              <div className="animate-pulse space-y-4 w-full px-4">
                {[1, 2, 3].map((i) => (
                  <div key={i} className="h-32 bg-gray-200 rounded-xl" />
                ))}
              </div>
            </div>
          </div>
        </SheetContent>
      </Sheet>
    );
  }

  // Error state
  if (error) {
    return (
      <Sheet>
        <SheetContent>
          <div className="flex flex-col mx-auto w-full bg-white max-w-md h-screen">
            <div className="bg-primary text-secondary p-4 flex items-center justify-between">
              <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
                {translate("Addresses")}
              </h1>
            </div>
            <div className="flex flex-col items-center justify-center h-full px-6">
              <p className="text-red-500 text-center mb-4">
                {translate("FailedToLoadAddress")}
              </p>
              <Button
                variant="secondary"
                onClick={() => window.location.reload()}
                className="w-full h-14 bg-secondary text-lg text-primary rounded-full font-semibold"
              >
                {translate("Retry")}
              </Button>
            </div>
          </div>
        </SheetContent>
      </Sheet>
    );
  }
  return (
    <Sheet open={props.open} onOpenChange={props.onClose}>
      <SheetContent className="p-0 mx-auto w-full max-w-md overflow-y-auto">
        <div className="flex flex-col mx-auto w-full bg-white h-screen">
          <div className="bg-secondary text-primary p-4 flex items-center justify-between">
            <SheetTrigger asChild>
              <ChevronLeft className="w-6 h-6 cursor-pointer" />
            </SheetTrigger>
            <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
              {translate("Addresses")}
            </h1>
          </div>

          <div className="flex-1 bg-white">
            {addresses.length > 0 ? (
              // Saved Addresses View
              <div className="flex flex-col mt-4">
                <p className="text-primary text-lg font-medium px-4 mb-3">
                  {translate("SavedAddress")}
                </p>
                {addresses.map((address) => (
                  <AddressCard
                    key={address.addressID}
                    address={address as Address}
                  />
                ))}
              </div>
            ) : (
              // Empty State View
              <div className="flex flex-col items-center justify-center px-6 mt-20">
                <div className="mb-10">
                  <img
                    src="/images/AddressMotor.svg"
                    alt="No addresses"
                    className="w-[257px] h-[182px] object-contain"
                  />
                </div>
                <div className="text-center">
                  <h2 className="text-primary text-3xl font-bold mb-4">
                    {translate("Oops")}
                  </h2>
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
                    // setShowAddAddressSheet(true);
                    router.push("/profile/address/new_address");
                  }
                }}
                className="w-full h-14 bg-secondary text-lg text-green-800 rounded-full font-semibold"
              >
                <Plus
                  className="mr-2"
                  style={{ width: "24px", height: "24px" }}
                />
                {translate("AddNewAddress")}
              </Button>
            </div>
          </div>
        </div>
        {/* <AddNewAddressSheet
          open={showAddAddressSheet}
          onClose={() => {
            setShowAddAddressSheet(false);
          }}
        /> */}
      </SheetContent>
    </Sheet>
  );
}
