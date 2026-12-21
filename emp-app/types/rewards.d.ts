// Interfaces for Voucher Details

interface Validity {
    validityId: string;
    validUponRedemption: boolean;
    validityPeriod: number;
    validityEndAt: string;
    validityStartAt: string;
    voucherDetailsId: string;
}

interface VoucherValidityStore {
    voucherValidityId: string;
    voucherDetailsId: string;
    storeId: string;
}

interface CatalogueCategory {
    categoryId: string;
    type: string;
    orderType: string;
    name: string;
    nameCn: string;
    nameBm: string;
    nameKr: string;
    description: string;
    descriptionCn: string;
    descriptionBm: string;
    descriptionKr: string;
    createdBy: string | null;
    updatedBy: string | null;
    createdAt: string;
    updatedAt: string;
}

interface Campaign {
    campaignId: string;
    name: string;
    nameCn: string;
    nameBm: string;
    nameKr: string;
    description: string;
    descriptionCn: string;
    descriptionBm: string;
    descriptionKr: string;
    validityStart: string;
    validityEnd: string;
    termAndCondition: string[];
    termAndConditionCn: string[];
    termAndConditionBm: string[];
    termAndConditionKr: string[];
    createdBy: string | null;
    updatedBy: string | null;
    createdAt: string;
    updatedAt: string;
}

interface RewardCampaign {
    rewardCampaignId: string;
    campaignCode: string;
    claimedAmount: number | null;
    totalClaim: number | null;
    remarks: string | null;
    rewardId: string;
    campaignId: string;
    campaign: Campaign;
}

interface CatalogueDetails {
    name: string;
    value: number;
    nameBm: string;
    nameCn: string;
    nameKr: string;
    imageUrl: string;
    cashPrice: number | null;
    pointPrice: number;
    redemptionMethod: string;
    termAndCondition: string[];
    termAndConditionBm: string[];
    termAndConditionCn: string[];
    termAndConditionKr: string[];
}

interface RewardCatalogue {
    rewardId: string;
    name: string;
    nameCn: string;
    nameBm: string;
    nameKr: string;
    imageUrl: string;
    cashPrice: number | null;
    pointPrice: number;
    value: number;
    valueType: string;
    redemptionValidity: number;
    redemptionStart: string;
    redemptionEnd: string;
    redemptionMethod: string;
    paymentMethod: string[];
    paymentMethodCn: string[];
    paymentMethodBm: string[];
    paymentMethodKr: string[];
    termAndCondition: string[];
    termAndConditionCn: string[];
    termAndConditionBm: string[];
    termAndConditionKr: string[];
    maxUserRedemption: number;
    totalRedemption: number;
    currentRedemptionCount: number;
    membershipTier: string[];
    qrCode: string | null;
    barCode: string | null;
    rewardType: string;
    status: string;
    isStackable: boolean | null;
    isBundleable: boolean | null;
    purchaseQuantity: number | null;
    freeQuantity: number | null;
    createdAt: string;
    updatedAt: string;
    createdBy: string | null;
    updatedBy: string | null;
    expiredAt: string;
    rewardCode: string;
    description: string;
    descriptionCn: string;
    descriptionBm: string;
    descriptionKr: string;
    validUponRedemptionFlag: boolean | null;
    minSpendingAmount: number | null;
    categoryId: string;
    catalogueCategory: CatalogueCategory;
    rewardCampaign: RewardCampaign[];
}

interface VoucherDetails {
    voucherDetailsId: string;
    catalogueDetails: CatalogueDetails;
    redeemByStoreId: string;
    redeemAt: string;
    expiredAt: string;
    useByStoreId: string | null;
    useAtStore: string | null;
    status: string;
    createdAt: string;
    updatedAt: string;
    rewardId: string;
    orderId: string;
    accountId: string;
    rewardCatalogue: RewardCatalogue;
    validity: Validity[];
    voucherValidityStore: VoucherValidityStore[];
    catalogueCategory: CatalogueCategory;
    rewardCampaign: RewardCampaign[];
    id: string;
    paymentMethod: string[];
    termAndCondition: string[];
    image: string;
    displayAmount: string;
    name: string;
    validUntil: string;
}