import React, {
  createContext,
  useState,
  useContext,
  type ReactNode,
  useEffect,
  useRef,
  useCallback,
} from "react";
import { SessionProvider } from "next-auth/react";
import { type MenuItemProps } from "@/models/menuItemModel";
import type { VoucherDraft } from "@/lib/voucherFlow";
import { LoyaltyAccount } from "@/models/loyalty/loyalty_acc_Model";
import { set } from "date-fns";

interface SelectedReservationOutlet {
  id: string | null;
  name: string | null;
  address: string | null;
  hours: string | null;
  isOpen: boolean | null;
  image: string | null;
  phone: string | null;
  distance: string | null;
  lat: number | null;
  lng: number | null;
}

type SelectedVouchers = {
  id?: string;
  menuGroup: string;
  itemID: string;
  itemName: string;
  itemQty: string;
  itemPrice: string;
  sizeID: string;
  specialInstruction: string;
  promoCode: string;
  minSpendingAmount: number;
  voucherCode: string;
  discountMenuItemCodes?: string[];
  voucherTypes: string;
  voucherType: string;
  campaignId: string;
  menuId?: string;
  isAllMenuItem?: boolean;
  menuItemCodes?: string[];
  maxCapped?: number;
  applyQuantity?: number;
  discountAmount?: number;
  /** Configured RM amount of an absolute voucher; never overwritten by order-tax results. */
  absoluteAmount?: number;
  discountPercentage?: number;
  quantity?: number;
  isLowestPrice?: boolean;
  isCampaign?: boolean;
  isBundleable?: boolean;
  valueType?: string;
  value?: string | number;
  includeToppingPrice?: boolean;
  rewardType?: string;
  isBuyOneGetOne?: boolean;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
  type?: string;
  isStackable?: string;
  priority?: number;
  storeList?: string[];
  expiredAt?: Date;
  orderType?: string[];
  actualApplyQuantity?: number;
  menuCategoryId?: number[];
  productType?: string;
  applicableProductType?: string;
  freeProductType?: string | null;
  freeMenuItemCodes?: string[] | null;
  freeMenuCategoryId?: Array<string | number> | null;
  fixedPrice?: number;
};

interface SelectedPickupOutlet {
  id: string | null;
  name: string | null;
  address: string | null;
  hours: string | null;
  isOpen: boolean | null;
  image: string | null;
  phone: string | null;
  distance: string | null;
  lat: number | null;
  lng: number | null;
  storePickUpStart: string | null;
  storePickUpEnd: string | null;
  storeDeliveryStart: string | null;
  storeDeliveryEnd: string | null;
  storePickUpInterval: number | null;
  storeDeliveryInterval: number | null;
  storeTypeOrderPeriod: number | null;
  storeTypeCustInterval_Mins: number | null;
  storePickUpEstimated: number | null;
  storeDeliveryEstimated: number | null;
  storePickupTimeSlot: string | null;
  storeDeliveryTimeSlot: string | null;
  storeWeekendMon?: string | null;
  storeWeekendTue?: string | null;
  storeWeekendWed?: string | null;
  storeWeekendThu?: string | null;
  storeWeekendFri?: string | null;
  storeWeekendSat?: string | null;
  storeWeekendSun?: string | null;
  storePriceTier?: number | null;
  storeOperationStart: string | null;
  storeOperationEnd: string | null;
  storeDeliveryFirstInterval: number | null;
  storePickUpFirstInterval: number | null;
  serviceType: string | null;
  serviceHours: string | null;
  tax1Applicable?: string | null;
  tax2Applicable?: string | null;
  tax1?: number | null;
  tax2?: number | null;
  isBusy?: string | null;
  storeActive?: string | null;
}

interface SelectedDeliveryAddress {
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
}

interface SubmitOrderResponse {
  session: {
    orderDate: string;
    storeID: string;
    sessionID: string;
    orderType: string;
    userName: string;
    phoneNumber: string;
    userEmail: string;
    accID: string;
    storeBrand: string;
    orderNote: string;
  };
  request: {
    items: {
      menuGroup: string;
      itemID: string;
      toppingList: string;
      toppingPrice: string;
      itemQty: string;
      itemPrice: string;
      totalPrice: string;
      sizeID: string;
      specialInstruction: string;
      itemName: string;
      promoID: string;
      promoDetailID: string;
    }[];
  };
  serviceTax: {
    tax_1: string;
    tax_2: string;
  };
  total: {
    subTotal: number;
    grandTotal: number;
  };
  delivery: {
    deliveryFees: number;
    deliveryTax: number;
    dlpuDateTime: string;
  };
  cultery: {
    isCultery: string;
  };
  voucher: {
    voucherList: {
      menuGroup: string;
      itemID: string;
      itemName: string;
      itemQty: string;
      itemPrice: string;
      sizeID: string;
      specialInstruction: string;
    }[];
  };
  addressInfo: {
    orderAddress: string;
    orderPostcode: string;
    orderLatitude: string;
    orderLongitude: string;
  };
  payment: {
    paymentType: string;
  };
}

type PaymentTimer = {
  sessionID: string;
  expiresAt: number;
};

type ItemPackaging = {
  id: string;
  productCode: string;
  sizeID: string;
  menuGroup: string;
  unitPrice: number;
  toppingPrice: number;
  quantity: number;
  itemProductCode: string;
  remarks: string;
  sizeName: string;
  name: string;
  packagingSizeID: string;
  toppingNames?: string;
  topping?: ToppingList;
};

type ToppingItem = {
  ingredientId: string;
  ingredientType: string;
  ingredientName: string;
  ingredientCode: string;
  productID: string;
  ingredientSizeCode: string;
  ingredientGroup: string;
  unitPrice: number;
  maxToppingCount: string;
  baseTopping: boolean;
  isSelected: boolean;
};

type ToppingList = {
  toppingList: string;
  baseToppingList: ToppingItem[];
  additionalToppingList: ToppingItem[];
  toppingPrice: number;
  toppingName?: string;
};

type FreeItemProduct = {
  image: string;
  name: string;
  productCode: string;
  productID: string;
  productType: string;
  tierNo: number;
  price: number;
  categoryID: number;
  category: string;
  sizeID: string;
  sizeName: string;
  desc: string;
  type: string;
  storeBrand: string;
  histOrderQty: number;
  packaging: Packaging;
  productWeight: number;
  rewardId: string;
  voucherType: string;
  rewardName: string;
  campaignId: string;
  menuItemCodes: string[];
};

type Packaging = {
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
  takeawaySizeId: string;
};

type Category = {
  categoryId: string;
  categoryType: string;
  categoryName: string;
  categoryDesc: string;
  categorySeq: number;
  categoryImageActive: string;
  categoryImageInactive: string;
  categoryStatus: string;
  categoryDisplayName: string;
  products: FreeItemProduct[];
};

export type RawToppingApi = {
  ingredientId: string;
  ingredientName?: string;
  ingredientCode?: string;
  ingredientType?: string;
  ingredientGroup?: string;
  ingredientGroupName?: string;
  ingredientSizeID?: string;
  unitPrice?: number;
  baseTopping?: string | boolean;
  isCondi?: boolean;
  selectionRangeMin?: number;
  selectionRangeMax?: number;
  availableStatus?: string;
  isSelected?: boolean;
  isExtraChoice?: boolean;
  modifierGroupSequence: number;
  modifierSequence: number;
  startTime?: string;
  endTime?: string;
  isBlocked?: boolean;
  image?: string;
};

export type MenuToppingItem = {
  ingredientId: string;
  optionKey: string;
  ingredientName: string;
  ingredientCode: string;
  ingredientSizeID: string;
  ingredientType: string;
  ingredientGroup: string;
  ingredientGroupName: string;
  unitPrice: number;
  baseTopping: boolean;
  isCondi: boolean;
  selectionRangeMin: number;
  selectionRangeMax: number;
  availableStatus: string;
  subtitle: "STANDARD" | "BASE";
  isExtraChoice: boolean;
  startTime?: string;
  endTime?: string;
  isBlocked?: boolean;
  image?: string;
};

export type ToppingGroup = {
  groupName: string;
  displayName: string;
  description: string;
  selectionRangeMax: number;
  selectionRangeMin: number;
  toppings: MenuToppingItem[];
  hasMandatory: boolean;
};

// Selection state per group
export type GroupSelectionState = {
  selectedIds: string[];
  subtitles: Record<string, "STANDARD" | "EXTRA">;
};

export type GroupSelection = Record<string, GroupSelectionState>;

interface AppContextType {
  voucherDraft: VoucherDraft | null;
  setVoucherDraft: React.Dispatch<React.SetStateAction<VoucherDraft | null>>;
  // Existing context properties
  sessionId: string | null;
  setSessionId: React.Dispatch<React.SetStateAction<string | null>>;
  orderId: string | null;
  setOrderId: React.Dispatch<React.SetStateAction<string | null>>;
  cart: MenuItemProps[];
  setCart: React.Dispatch<React.SetStateAction<MenuItemProps[]>>;
  phoneNumber: string | null;
  setPhoneNumber: React.Dispatch<React.SetStateAction<string | null>>;
  store: string | null;
  setStore: React.Dispatch<React.SetStateAction<string | null>>;
  orderType: string | null;
  setOrderType: React.Dispatch<React.SetStateAction<string | null>>;
  sso: string | null;
  setSSO: React.Dispatch<React.SetStateAction<string | null>>;
  pendingPayment: string | null;
  setPendingPayment: React.Dispatch<React.SetStateAction<string | null>>;
  selectedPickupOutlet: SelectedPickupOutlet | null;
  setSelectedPickupOutlet: React.Dispatch<
    React.SetStateAction<SelectedPickupOutlet | null>
  >;
  isPickupOutletValid: () => boolean;
  selectedDeliveryOutlet: SelectedPickupOutlet | null;
  setSelectedDeliveryOutlet: React.Dispatch<
    React.SetStateAction<SelectedPickupOutlet | null>
  >;
  selectedDeliveryAddress: SelectedDeliveryAddress | null;
  setSelectedDeliveryAddress: React.Dispatch<
    React.SetStateAction<SelectedDeliveryAddress | null>
  >;
  selectedDateTime: Date | null;
  setSelectedDateTime: React.Dispatch<React.SetStateAction<Date | null>>;
  resetStoreAndAddressSelection: () => void;
  resetAllAppContext: () => void; // Add this line
  clearAllAppContext: () => void;
  selectedReservationOutlet: SelectedReservationOutlet;
  setSelectedReservationOutlet: React.Dispatch<
    React.SetStateAction<SelectedReservationOutlet>
  >;
  selectedReservationDateTime: Date | null;
  setSelectedReservationDateTime: React.Dispatch<
    React.SetStateAction<Date | null>
  >;
  voucherDiscount: number;
  setVoucherDiscount: React.Dispatch<React.SetStateAction<number>>;
  deliveryFee: number;
  setDeliveryFee: React.Dispatch<React.SetStateAction<number>>;
  token: string | null;
  setToken: React.Dispatch<React.SetStateAction<string | null>>;
  dateTimePickerRef: React.RefObject<HTMLButtonElement | null>;
  returnUrl: string | undefined;
  setReturnUrl: React.Dispatch<React.SetStateAction<string | undefined>>;
  // New properties
  storeId: string | null;
  setStoreId: React.Dispatch<React.SetStateAction<string | null>>;
  reservationTime: string | null;
  setReservationTime: React.Dispatch<React.SetStateAction<string | null>>;
  isEwalletPayment: boolean;
  setIsEwalletPayment: React.Dispatch<React.SetStateAction<boolean>>;
  submitOrderResponse: SubmitOrderResponse | null;
  setSubmitOrderResponse: React.Dispatch<
    React.SetStateAction<SubmitOrderResponse | null>
  >;
  voucherAmount: number;
  setVoucherAmount: React.Dispatch<React.SetStateAction<number>>;
  selectedVouchers: SelectedVouchers[] | null;
  setSelectedVouchers: React.Dispatch<
    React.SetStateAction<SelectedVouchers[] | null>
  >;
  valueType: string | null;
  setValueType: React.Dispatch<React.SetStateAction<string | null>>;
  rewardType: string | null;
  setRewardType: React.Dispatch<React.SetStateAction<string | null>>;
  maxCapped: number | null;
  setMaxCapped: React.Dispatch<React.SetStateAction<number | null>>;
  menuItemCodes: string[] | null;
  setMenuItemCodes: React.Dispatch<React.SetStateAction<string[] | null>>;
  deliveryDistance: number | null;
  setDeliveryDistance: React.Dispatch<React.SetStateAction<number | null>>;
  paymentMethod: string | null;
  setPaymentMethod: React.Dispatch<React.SetStateAction<string | null>>;
  selectedDateDifference: number;
  setSelectedDateDifference: React.Dispatch<React.SetStateAction<number>>;
  itemPackaging: ItemPackaging[];
  setItemPackaging: React.Dispatch<React.SetStateAction<ItemPackaging[]>>;
  subTotal: number | null;
  setSubTotal: React.Dispatch<React.SetStateAction<number | null>>;
  freeItemList: Category[] | null;
  setFreeItemList: React.Dispatch<React.SetStateAction<Category[] | null>>;
  orderTypeMenuPricing: string | null;
  setOrderTypeMenuPricing: React.Dispatch<React.SetStateAction<string | null>>;
  deferredPrompt: any;
  setDeferredPrompt: React.Dispatch<React.SetStateAction<any>>;
  paymentTimers: PaymentTimer[];
  setPaymentTimers: React.Dispatch<React.SetStateAction<PaymentTimer[]>>;
  startPaymentTimer: (sessionID: string, durationSeconds?: number) => void;
  getPaymentTimeLeft: (sessionID: string) => number;
  clearPaymentTimer: (sessionID: string) => void;
  mealDataForOrder: {
    menuItemId: string;
    mealData: {
      mealName: string;
      mealPrice: number;
      mealToppingList: string;
      mealToppingPrice: number;
      mealDrink: string;
      mealSnackNames: string[];
      mealSelections?: Record<
        string,
        {
          selectedIds: string[];
          subtitles: Record<string, string>;
        }
      >;
    };
    quantity: number;
    sizeID: string;
    productCode: string;
    image: string;
    packaging: Packaging;
    productWeight: number;
  } | null;
  setMealDataForOrder: React.Dispatch<
    React.SetStateAction<{
      menuItemId: string;
      mealData: {
        mealName: string;
        mealPrice: number;
        mealToppingList: string;
        mealToppingPrice: number;
        mealDrink: string;
        mealSnackNames: string[];
        mealSelections?: Record<
          string,
          {
            selectedIds: string[];
            subtitles: Record<string, string>;
          }
        >;
      };
      quantity: number;
      sizeID: string;
      productCode: string;
      image: string;
      packaging: Packaging;
      productWeight: number;
    } | null>
  >;
  pendingBlockedItems: Array<{ productCode: string; id: string }>;
  setPendingBlockedItems: React.Dispatch<
    React.SetStateAction<Array<{ productCode: string; id: string }>>
  >;
  comboMealsDataCache: ComboMealData[] | null;
  setComboMealsDataCache: React.Dispatch<
    React.SetStateAction<ComboMealData[] | null>
  >;
  pendingMenuMode: "ala-carte" | "meal" | null;
  setPendingMenuMode: React.Dispatch<
    React.SetStateAction<"ala-carte" | "meal" | null>
  >;
  pendingSelectedComboMeal: {
    combo: ComboMealData;
    meal: {
      mealId: string;
      mealName: string;
      mealCategory: string;
      mealPrice: number;
    };
  } | null;
  setPendingSelectedComboMeal: React.Dispatch<
    React.SetStateAction<{
      combo: ComboMealData;
      meal: {
        mealId: string;
        mealName: string;
        mealCategory: string;
        mealPrice: number;
      };
    } | null>
  >;
}

export type UpsellingMeal = {
  mealId: string;
  mealName: string;
  mealCategory: string;
  mealPrice: number;
  mapType: string | null;
};

export type UpsellingItem = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: UpsellingMeal[];
};

export type ComboMealData = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: {
    mealId: string;
    mealName: string;
    mealCategory: string;
    mealPrice: number;
  }[];
};

interface AppProviderProps {
  children: ReactNode;
}

export interface CreateSessionRequestBody {
  orderDate: string;
  storeID: string;
  sessionID: string;
  priceTier: string;
  tableNo: string;
  orderType: string;
  phoneNumber: string;
}

const AppContext = createContext<AppContextType | undefined>(undefined);

const LOCAL_STORAGE_KEY = "appContext";

// Outlet selection is only valid for 30 minutes
const OUTLET_TTL_MS = 30 * 60 * 1000;

const clearAppContext = () => {
  localStorage.removeItem(LOCAL_STORAGE_KEY);
  setPickupOutletSelectedAt(null);
};
const PICKUP_OUTLET_SELECTED_AT_KEY = "appContext_pickupOutletSelectedAt";

const getPickupOutletSelectedAt = (): number | null => {
  try {
    const raw = localStorage.getItem(PICKUP_OUTLET_SELECTED_AT_KEY);
    const ts = raw ? Number(raw) : 0;
    return Number.isFinite(ts) && ts > 0 ? ts : null;
  } catch {
    return null;
  }
};

const setPickupOutletSelectedAt = (ts: number | null) => {
  try {
    if (ts === null) {
      localStorage.removeItem(PICKUP_OUTLET_SELECTED_AT_KEY);
    } else {
      localStorage.setItem(PICKUP_OUTLET_SELECTED_AT_KEY, String(ts));
    }
  } catch (error) {
    console.error("Error saving pickup outlet selected timestamp:", error);
  }
};

type StoredAppState = {
  sessionId: string | null;
  orderId: string | null;
  cart: MenuItemProps[];
  phoneNumber: string | null;
  store: string | null;
  orderType: string | null;
  token: string | null;
  sso: string | null;
  pendingPayment: string | null;
  selectedPickupOutlet: SelectedPickupOutlet | null;
  selectedDeliveryOutlet: SelectedPickupOutlet | null;
  selectedDeliveryAddress: SelectedDeliveryAddress | null;
  selectedDateTime: string | null;
  selectedReservationOutlet: SelectedReservationOutlet;
  selectedReservationDateTime: string | null;
  voucherDiscount: number;
  selectedVouchers: SelectedVouchers[] | null;
  deliveryFee: number;
  returnUrl: string | undefined;
  storeId: string | null;
  itemPackaging: ItemPackaging[];
  orderTypeMenuPricing: string | null;
  paymentTimers: PaymentTimer[];
  comboMealsDataCache: ComboMealData[] | null;
  pendingMenuMode: "ala-carte" | "meal" | null;
};

const loadFromLocalStorage = (): StoredAppState | null => {
  try {
    const savedState = localStorage.getItem(LOCAL_STORAGE_KEY);
    if (savedState) {
      const parsedState = JSON.parse(savedState) as StoredAppState;

      return {
        ...parsedState,
        selectedPickupOutlet: parsedState.selectedPickupOutlet || null,
        selectedVouchers: Array.isArray(parsedState.selectedVouchers)
          ? parsedState.selectedVouchers
          : null,
        selectedDeliveryAddress: parsedState.selectedDeliveryAddress || null,
        orderType: parsedState.orderType || null,
        selectedDateTime:
          parsedState.selectedDateTime &&
          new Date(parsedState.selectedDateTime).getTime() > Date.now()
            ? parsedState.selectedDateTime
            : null,
        selectedReservationDateTime:
          parsedState.selectedReservationDateTime || null,
        selectedReservationOutlet: parsedState.selectedReservationOutlet || {
          id: null,
          name: null,
          address: null,
          hours: null,
          isOpen: null,
          image: null,
          phone: null,
          distance: null,
          lat: null,
          lng: null,
          orderTypeMenuPricing: parsedState.orderTypeMenuPricing ?? null,
        },
      };
    }
  } catch (error) {
    console.error("Error loading state from localStorage:", error);
  }
  return null;
};

export const AppProvider: React.FC<AppProviderProps> = ({ children }) => {
  const initialState = loadFromLocalStorage();

  const [selectedReservationOutlet, setSelectedReservationOutlet] =
    useState<SelectedReservationOutlet>(
      initialState?.selectedReservationOutlet || {
        id: null,
        name: null,
        address: null,
        hours: null,
        isOpen: null,
        image: null,
        phone: null,
        distance: null,
        lat: null,
        lng: null,
      },
    );

  const [selectedPickupOutlet, setSelectedPickupOutletState] =
    useState<SelectedPickupOutlet | null>(
      initialState?.selectedPickupOutlet ?? null,
    );

  const setSelectedPickupOutlet = useCallback<
    React.Dispatch<React.SetStateAction<SelectedPickupOutlet | null>>
  >((outlet) => {
    setSelectedPickupOutletState((previous) => {
      const next =
        typeof outlet === "function" ? outlet(previous) : outlet;
      setPickupOutletSelectedAt(next?.id ? Date.now() : null);
      return next;
    });
  }, []);

  const [selectedDeliveryOutlet, setSelectedDeliveryOutlet] =
    useState<SelectedPickupOutlet | null>(
      initialState?.selectedDeliveryOutlet ?? null,
    );

  const [selectedDeliveryAddress, setSelectedDeliveryAddress] =
    useState<SelectedDeliveryAddress | null>(
      initialState?.selectedDeliveryAddress ?? null,
    );

  const [orderType, setOrderType] = useState<string | null>(
    initialState?.orderType ?? null,
  );

  // Add the new state with your existing states
  const [storeId, setStoreId] = useState<string | null>(
    initialState?.storeId ?? null,
  );

  const [reservationTime, setReservationTime] = useState<string | null>(null);

  const [voucherAmount, setVoucherAmount] = useState<number>(0);

  const [selectedVouchers, setSelectedVouchers] = useState<
    SelectedVouchers[] | null
  >(initialState?.selectedVouchers ?? null);

  const [valueType, setValueType] = useState<string | null>(null);

  const [rewardType, setRewardType] = useState<string | null>(null);

  const [menuItemCodes, setMenuItemCodes] = useState<string[] | null>(null);

  const [maxCapped, setMaxCapped] = useState<number | null>(null);

  const [deliveryDistance, setDeliveryDistance] = useState<number | null>(null);

  const [itemPackaging, setItemPackaging] = useState<ItemPackaging[]>(
    initialState?.itemPackaging ?? [],
  );

  const [subTotal, setSubTotal] = useState<number | null>(null);
  const [freeItemList, setFreeItemList] = useState<Category[] | null>(null);
  const [orderTypeMenuPricing, setOrderTypeMenuPricing] = useState<
    string | null
  >(initialState?.orderTypeMenuPricing ?? null);

  const [deferredPrompt, setDeferredPrompt] = useState<any>(null);

  useEffect(() => {
    if ((window as any)._deferredInstallPrompt) {
      setDeferredPrompt((window as any)._deferredInstallPrompt);
      (window as any)._deferredInstallPrompt = null;
    }

    const handler = (e: Event) => {
      e.preventDefault();
      setDeferredPrompt(e);
    };

    window.addEventListener("beforeinstallprompt", handler);

    return () => {
      window.removeEventListener("beforeinstallprompt", handler);
    };
  }, []);

  // Watch for orderType changes and clear appropriate values
  useEffect(() => {
    if (orderType === "delivery") {
      setSelectedPickupOutlet(null);
      //setStoreId(selectedDeliveryOutlet?.id ?? null);
    } else if (orderType === "pickup") {
      setSelectedDeliveryAddress(null);
      //setStoreId(selectedPickupOutlet?.id ?? null);
    }
  }, [orderType, setSelectedPickupOutlet]);

  const prevOutletIdRef = useRef(selectedPickupOutlet?.id ?? null);
  useEffect(() => {
    const outletId = selectedPickupOutlet?.id ?? null;
    const changed = outletId !== prevOutletIdRef.current;
    prevOutletIdRef.current = outletId;

    if (!outletId) {
      setPickupOutletSelectedAt(null);
    } else if (changed || getPickupOutletSelectedAt() === null) {
      setPickupOutletSelectedAt(Date.now());
    }
  }, [selectedPickupOutlet?.id]);

  const isPickupOutletValid = useCallback((): boolean => {
    if (!selectedPickupOutlet?.id) return false;
    const selectedAt = getPickupOutletSelectedAt();
    if (selectedAt === null) return false;
    return Date.now() - selectedAt < OUTLET_TTL_MS;
  }, [selectedPickupOutlet?.id]);

  useEffect(() => {
    if (!selectedPickupOutlet?.id) return;

    const selectedAt = getPickupOutletSelectedAt();
    if (selectedAt === null) return;

    const clearExpiredOutlet = () => {
      setSelectedPickupOutletState(null);
      setPickupOutletSelectedAt(null);
    };
    const remainingMs = OUTLET_TTL_MS - (Date.now() - selectedAt);

    if (remainingMs <= 0) {
      clearExpiredOutlet();
      return;
    }

    const timeout = window.setTimeout(clearExpiredOutlet, remainingMs);
    return () => window.clearTimeout(timeout);
  }, [selectedPickupOutlet?.id]);

  // useEffect(() => {
  //   if (orderType === "delivery") {
  //     setStoreId(deliveryStoreId);
  //   } else if (orderType === "pickup") {
  //     setStoreId(selectedPickupOutlet?.id ?? null);
  //   }
  // }, [orderType, deliveryStoreId, selectedPickupOutlet]);

  // Other state initializations
  const [sessionId, setSessionId] = useState<string | null>(
    initialState?.sessionId || null,
  );
  const [orderId, setOrderId] = useState<string | null>(
    initialState?.orderId || null,
  );
  const [cart, setCart] = useState<MenuItemProps[]>(initialState?.cart || []);
  const [voucherDraft, setVoucherDraft] = useState<VoucherDraft | null>(() => {
    if (typeof window === "undefined") return null;
    try {
      return JSON.parse(sessionStorage.getItem("voucherDraft") ?? "null") as VoucherDraft | null;
    } catch {
      return null;
    }
  });
  useEffect(() => {
    if (voucherDraft) sessionStorage.setItem("voucherDraft", JSON.stringify(voucherDraft));
    else sessionStorage.removeItem("voucherDraft");
  }, [voucherDraft]);
  const [phoneNumber, setPhoneNumber] = useState<string | null>(
    initialState?.phoneNumber || null,
  );
  const [store, setStore] = useState<string | null>(
    initialState?.store || null,
  );
  const [token, setToken] = useState<string | null>(
    initialState?.token || null,
  );
  const [sso, setSSO] = useState<string | null>(initialState?.sso || null);
  const [pendingPayment, setPendingPayment] = useState<string | null>(
    initialState?.pendingPayment || null,
  );
  const [selectedDateTime, setSelectedDateTime] = useState<Date | null>(() => {
    if (!initialState?.selectedDateTime) return null;
    const dt = new Date(initialState.selectedDateTime);
    return dt.getTime() > Date.now() ? dt : null;
  });

  const [selectedReservationDateTime, setSelectedReservationDateTime] =
    useState<Date | null>(
      initialState?.selectedReservationDateTime
        ? new Date(initialState.selectedReservationDateTime)
        : null,
    );
  const [voucherDiscount, setVoucherDiscount] = useState<number>(
    initialState?.voucherDiscount || 0,
  );

  const [deliveryFee, setDeliveryFee] = useState<number>(
    initialState?.deliveryFee ?? 0,
  );

  const dateTimePickerRef = useRef<HTMLButtonElement>(null);
  const [returnUrl, setReturnUrl] = useState<string | undefined>(
    () => localStorage.getItem("returnUrl") || undefined,
  );

  const [isEwalletPayment, setIsEwalletPayment] = useState<boolean>(false);

  const [submitOrderResponse, setSubmitOrderResponse] =
    useState<SubmitOrderResponse | null>(null);

  const [paymentMethod, setPaymentMethod] = useState<string | null>(null);

  const paymentTimersRef = useRef<PaymentTimer[]>(
    initialState?.paymentTimers ?? [],
  );

  const [paymentTimers, setPaymentTimers] = useState<PaymentTimer[]>(
    initialState?.paymentTimers ?? [],
  );

  const [selectedDateDifference, setSelectedDateDifference] =
    useState<number>(0);

  const [mealDataForOrder, setMealDataForOrder] = useState<{
    menuItemId: string;
    mealData: {
      mealName: string;
      mealPrice: number;
      mealToppingList: string;
      mealToppingPrice: number;
      mealDrink: string;
      mealSnackNames: string[];
      mealSelections?: Record<
        string,
        {
          selectedIds: string[];
          subtitles: Record<string, string>;
        }
      >;
    };
    quantity: number;
    sizeID: string;
    productCode: string;
    image: string;
    packaging: Packaging;
    productWeight: number;
  } | null>(null);

  const [pendingBlockedItems, setPendingBlockedItems] = useState<
    Array<{ productCode: string; id: string }>
  >([]);

  const [comboMealsDataCache, setComboMealsDataCache] = useState<
    ComboMealData[] | null
  >(initialState?.comboMealsDataCache ?? null);

  const [pendingMenuMode, setPendingMenuMode] = useState<
    "ala-carte" | "meal" | null
  >(initialState?.pendingMenuMode ?? null);

  const [pendingSelectedComboMeal, setPendingSelectedComboMeal] = useState<{
    combo: ComboMealData;
    meal: {
      mealId: string;
      mealName: string;
      mealCategory: string;
      mealPrice: number;
    };
  } | null>(null);

  const startPaymentTimer = useCallback(
    (sessionID: string, durationSeconds = 900, force = false) => {
      const existing = paymentTimersRef.current.find(
        (t) => t.sessionID === sessionID,
      );

      if (existing && !force) {
        return;
      }

      const expiresAt = Date.now() + durationSeconds * 1000;
      const updated = [
        ...paymentTimersRef.current.filter((t) => t.sessionID !== sessionID),
        { sessionID, expiresAt },
      ];
      paymentTimersRef.current = updated;
      setPaymentTimers(updated);
    },
    [],
  );

  const getPaymentTimeLeft = useCallback((sessionID: string): number => {
    const timer = paymentTimersRef.current.find(
      (t) => t.sessionID === sessionID,
    );
    if (!timer) return -1;
    return Math.max(0, Math.floor((timer.expiresAt - Date.now()) / 1000));
  }, []);

  const clearPaymentTimer = useCallback((sessionID: string) => {
    paymentTimersRef.current = paymentTimersRef.current.filter(
      (t) => t.sessionID !== sessionID,
    );
    setPaymentTimers(paymentTimersRef.current);
  }, []);

  const resetStoreAndAddressSelection = () => {
    setSelectedDeliveryOutlet(null);
    setSelectedPickupOutlet(null);
    setSelectedDeliveryAddress(null);
    setOrderType(null);
    setSelectedDateTime(null);
    setStoreId(null); // Add this line
  };

  // Function to clear all app context
  const resetAllAppContext = () => {
    setSessionId(null);
    setOrderId(null);
    setCart([]);
    setVoucherDraft(null);
    setPhoneNumber(phoneNumber);
    setStore(null);
    setOrderType(null);
    setToken(null);
    setSSO(null);
    setPendingPayment(null);
    setSelectedPickupOutlet(null);
    setSelectedDeliveryOutlet(null);
    setSelectedDeliveryAddress(null);
    setSelectedDateTime(new Date());
    setSelectedReservationDateTime(null);
    setVoucherDiscount(0);
    setDeliveryFee(0);
    setStoreId(null);
    setSelectedReservationOutlet({
      id: null,
      name: null,
      address: null,
      hours: null,
      isOpen: null,
      image: null,
      phone: null,
      distance: null,
      lat: null,
      lng: null,
    });
    setSelectedDateDifference(0);
    setItemPackaging([]);
    setSelectedVouchers([]);
    setOrderTypeMenuPricing(null);
    setPendingBlockedItems([]);
    clearAppContext();
  };

  const clearAllAppContext = () => {
    setSessionId(null);
    setOrderId(null);
    setCart([]);
    setVoucherDraft(null);
    setItemPackaging([]);
    setPhoneNumber(null);
    setStore(null);
    setOrderType(null);
    setToken(null);
    setSSO(null);
    setPendingPayment(null);
    setSelectedPickupOutlet(null);
    setSelectedDeliveryOutlet(null);
    setSelectedDeliveryAddress(null);
    setSelectedDateTime(new Date());
    setSelectedReservationDateTime(null);
    setVoucherDiscount(0);
    setDeliveryFee(0);
    setStoreId(null);
    setSelectedReservationOutlet({
      id: null,
      name: null,
      address: null,
      hours: null,
      isOpen: null,
      image: null,
      phone: null,
      distance: null,
      lat: null,
      lng: null,
    });
    setOrderTypeMenuPricing(null);
    setSelectedVouchers([]);
    setPendingBlockedItems([]);
    clearAppContext();
  };

  // Create state object for storage
  const state = {
    sessionId,
    orderId,
    cart,
    phoneNumber,
    store,
    orderType,
    token,
    sso,
    pendingPayment,
    selectedPickupOutlet,
    selectedDeliveryAddress,
    selectedDateTime,
    selectedReservationOutlet,
    selectedReservationDateTime,
    voucherDiscount,
    deliveryFee,
    returnUrl,
    storeId,
    selectedVouchers,
    selectedDateDifference,
    itemPackaging,
    orderTypeMenuPricing,
    paymentTimers,
    comboMealsDataCache,
    pendingMenuMode,
  };

  // Save to localStorage whenever relevant state changes
  useEffect(() => {
    try {
      console.log("State before saving:", state);
      localStorage.setItem(LOCAL_STORAGE_KEY, JSON.stringify(state));

      // Add null check for localStorage
      const savedData = localStorage.getItem(LOCAL_STORAGE_KEY);
      if (savedData) {
        console.log("State after saving:", JSON.parse(savedData));
      }
    } catch (error) {
      console.error("Error saving to localStorage:", error);
    }
  }, [
    sessionId,
    orderId,
    cart,
    phoneNumber,
    store,
    orderType,
    token,
    sso,
    pendingPayment,
    selectedPickupOutlet,
    selectedDeliveryAddress,
    selectedDateTime,
    selectedReservationOutlet,
    selectedReservationDateTime,
    voucherDiscount,
    selectedVouchers,
    deliveryFee,
    returnUrl,
    storeId,
    selectedDateDifference,
    itemPackaging,
    orderTypeMenuPricing,
    paymentTimers,
    comboMealsDataCache,
    pendingMenuMode,
  ]);

  const value = {
    voucherDraft,
    setVoucherDraft,
    sessionId,
    setSessionId,
    orderId,
    setOrderId,
    cart,
    setCart,
    phoneNumber,
    setPhoneNumber,
    store,
    setStore,
    orderType,
    setOrderType,
    sso,
    setSSO,
    pendingPayment,
    setPendingPayment,
    selectedPickupOutlet,
    setSelectedPickupOutlet,
    isPickupOutletValid,
    selectedDeliveryOutlet,
    setSelectedDeliveryOutlet,
    selectedDeliveryAddress,
    setSelectedDeliveryAddress,
    selectedDateTime,
    setSelectedDateTime,
    selectedReservationOutlet,
    setSelectedReservationOutlet,
    selectedReservationDateTime,
    setSelectedReservationDateTime,
    resetStoreAndAddressSelection,
    resetAllAppContext,
    clearAllAppContext,
    voucherDiscount,
    setVoucherDiscount,
    deliveryFee,
    setDeliveryFee,
    token,
    setToken,
    dateTimePickerRef,
    returnUrl,
    setReturnUrl,
    storeId,
    setStoreId,
    reservationTime,
    setReservationTime,
    voucherAmount,
    setVoucherAmount,
    selectedVouchers,
    setSelectedVouchers,
    valueType,
    setValueType,
    rewardType,
    setRewardType,
    menuItemCodes,
    setMenuItemCodes,
    maxCapped,
    setMaxCapped,
    deliveryDistance,
    setDeliveryDistance,
    //   deliveryStoreId,
    // setDeliveryStoreId,
    isEwalletPayment,
    setIsEwalletPayment,
    submitOrderResponse,
    setSubmitOrderResponse,
    paymentMethod,
    setPaymentMethod,
    selectedDateDifference,
    setSelectedDateDifference,
    itemPackaging,
    setItemPackaging,
    subTotal,
    setSubTotal,
    freeItemList,
    setFreeItemList,
    orderTypeMenuPricing,
    setOrderTypeMenuPricing,
    deferredPrompt,
    setDeferredPrompt,
    paymentTimers,
    setPaymentTimers,
    startPaymentTimer,
    getPaymentTimeLeft,
    clearPaymentTimer,
    mealDataForOrder,
    setMealDataForOrder,
    pendingBlockedItems,
    setPendingBlockedItems,
    comboMealsDataCache,
    setComboMealsDataCache,
    pendingMenuMode,
    setPendingMenuMode,
    pendingSelectedComboMeal,
    setPendingSelectedComboMeal,
  };

  return <AppContext.Provider value={value}>{children}</AppContext.Provider>;
};

export const useAppContext = (): AppContextType => {
  const context = useContext(AppContext);

  if (context === undefined) {
    throw new Error("useAppContext must be used within an AppProvider");
  }
  return context;
};

export default AppContext;
