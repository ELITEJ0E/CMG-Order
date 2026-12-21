interface ProfileData {
  accID?: string;
  accPhone?: string;
  accName?: string;
  accTier?: string;
  acc_Addresses?: Array<any>;
  acc_wallet?: Array<any>;
  acc_gender?: string;
  acc_email?: string;
  acc_dob?: string;
  [key: string]: any;
}

export function profileCompleteCalculate(
  accData?: ProfileData,
  requiredFields?: string[],
) {
  if (!accData || !requiredFields) {
    return { completionPercentage: 0, completedItems: {} };
  }

  const completed = {
    accName: false,
    acc_gender: false,
    acc_email: false,
    acc_dob: false,
    ShippingDetails: false,
  };

  completed.accName = !!(accData.accName && accData.accName.trim() !== "");
  completed.acc_gender = !!(
    accData.acc_gender && accData.acc_gender.trim() !== ""
  );
  completed.acc_email = !!(
    accData.acc_email && accData.acc_email.trim() !== ""
  );
  completed.acc_dob = !!(accData.acc_dob && accData.acc_dob.trim() !== "");

  // Check Shipping Details 
  completed.ShippingDetails = !!(
    accData.acc_Addresses &&
    Array.isArray(accData.acc_Addresses) &&
    accData.acc_Addresses.length > 0 &&
    accData.acc_Addresses.some(
      (addr: any) => addr.address && addr.address.trim() !== "",
    )
  );

  const values = Object.values(completed);
  const total = values.length;
  const completedCount = values.filter(Boolean).length;
  const percentage = Math.round((completedCount / total) * 100);
  return {
    completionPercentage: Math.min(percentage, 100),
    completedItems: completed,
  };
}
