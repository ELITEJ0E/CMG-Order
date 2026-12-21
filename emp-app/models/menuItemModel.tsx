export interface Flag {
  flagName: string;
  flagProp: string;
  flagImage: string;
}

export interface Packaging {
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
  takeawaySizeId: string;
}

export interface ToppingList {
  toppingList: string;
  baseToppingList: ToppingItem[];
  additionalToppingList: ToppingItem[];
  toppingPrice: number;
  toppingName?: string;
}

export interface ToppingItem {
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
}

export interface Campaigns {
  id: number;
  type: string;
  campaignName: string;
  overridePrice: number;
  buyQty: number;
  freeQty: number;
  multiplierValue: number;
  stampThreshold: string;
  dayControl: string;
  dateFrom: Date;
  dateTo: Date;
  timeFrom: Date;
  timeTo: Date;
  isStackable: string;
  priority: number;
}

export type ComboMealItem = {
  mealId: string;
  mealName: string;
  mealCategory: string;
  mealPrice: number;
};

export type ComboMealData = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: ComboMealItem[];
};

export class MenuItemProps {
  id: string;
  image: string;
  name: string;
  groupName: string;
  productCode: string;
  productType: string;
  productID?: string;
  rating: string;
  price: number;
  category: string;
  categoryID?: number;
  sizeID: string;
  sizeName: string;
  quantity: number;
  flags?: Flag[];
  desc?: string;
  type: string;
  tierNo?: number;
  variation?: string;
  remarks?: string;
  histOrderQty?: number;
  packaging?: Packaging;
  fullPrice?: number;
  isBlocked?: boolean;
  topping?: ToppingList;
  toppingList?: string;
  toppingName?: string;
  toppingPrice?: number;
  productWeight?: number;
  isFreeItem?: boolean;
  campaign?: Campaigns;
  normalPrice?: number;

  bread?: string;
  secondBread?: string;
  cheeseOption?: string;
  vegetables?: string[];
  vegetableDetails?: Record<string, string>;
  sauce?: string;
  drink?: string;
  cookies?: string[];
  snacks?: string[];
  snackDetails?: Record<string, number>;
  toppingSelections?: Record<
    string,
    {
      selectedIds: string[];
      subtitles: Record<string, string>;
    }
  >;
  itemIDSub?: string;
  menuItemId?: string;
  sizeCode?: string;

  mealName?: string;
  mealPrice?: number;
  mealToppingList?: string;
  mealToppingPrice?: number;
  mealDrink?: string;
  mealDrinkCode?: string;
  mealSnackNames?: string[];
  mealSelections?: Record<
    string,
    {
      selectedIds: string[];
      subtitles: Record<string, string>;
    }
  >;
  mealId?: string;
  mealData?: {
    mealName: string;
    mealPrice: number;
    mealToppingList: string;
    mealToppingPrice: number;
    mealDrink: string;
    mealDrinkCode: string;
    mealSnackNames: string[];
    mealSelections: Record<
      string,
      {
        selectedIds: string[];
        subtitles: Record<string, string>;
      }
    >;
    mealId?: string;
  };
  comboMealsData?: ComboMealData[];

  constructor(
    id = "",
    image = "",
    name = "",
    groupName = "",
    productCode = "",
    productType = "",
    productID = "",
    rating = "",
    price = 0.0,
    category = "",
    categoryID = 0,
    sizeID = "",
    sizeName = "",
    quantity = 0,
    flags: Flag[] = [],
    desc = "",
    type = "",
    tierNo = 0,
    variation = "",
    remarks = "",
    histOrderQty = 0,
    packaging?: Packaging,
    fullPrice = 0,
    isBlocked = false,
    topping?: ToppingList,
    toppingList?: string,
    toppingName?: string,
    toppingPrice?: number,
    productWeight = 0,
    campaign?: Campaigns,
    normalPrice?: number,

    isFreeItem?: boolean,
    bread?: string,
    secondBread?: string,
    cheeseOption?: string,
    vegetables?: string[],
    vegetableDetails?: Record<string, string>,
    sauce?: string,
    drink?: string,
    cookies?: string[],
    snacks?: string[],
    snackDetails?: Record<string, number>,
    toppingSelections?: Record<
      string,
      {
        selectedIds: string[];
        subtitles: Record<string, string>;
      }
    >,
    itemIDSub?: string,
    menuItemId?: string,
    sizeCode?: string,

    mealData?: {
      mealName: string;
      mealPrice: number;
      mealToppingList: string;
      mealToppingPrice: number;
      mealDrink: string;
      mealDrinkCode: string;
      mealSnackNames: string[];
      mealSelections: Record<
        string,
        {
          selectedIds: string[];
          subtitles: Record<string, string>;
        }
      >;
      mealId?: string;
    },
    comboMealsData?: ComboMealData[],
  ) {
    this.image = image;
    this.name = name;
    this.groupName = groupName;
    this.productCode = productCode;
    this.productType = productType;
    this.productID = productID;
    this.rating = rating;
    this.price = price;
    this.category = category;
    this.categoryID = categoryID;
    this.sizeID = sizeID;
    this.sizeName = sizeName;
    this.quantity = quantity;
    this.flags = flags;
    this.desc = desc;
    this.id = id;
    this.type = type;
    this.tierNo = tierNo;
    this.variation = variation;
    this.remarks = remarks;
    this.histOrderQty = histOrderQty;
    this.packaging = packaging;
    this.fullPrice = fullPrice;
    this.isBlocked = isBlocked;
    this.topping = topping;
    this.toppingList = toppingList;
    this.toppingName = toppingName;
    this.toppingPrice = toppingPrice;
    this.productWeight = productWeight;
    this.campaign = campaign;
    this.normalPrice = normalPrice;
    this.isFreeItem = isFreeItem;

    this.bread = bread;
    this.secondBread = secondBread;
    this.cheeseOption = cheeseOption;
    this.vegetables = vegetables;
    this.vegetableDetails = vegetableDetails;
    this.sauce = sauce;
    this.drink = drink;
    this.cookies = cookies;
    this.snacks = snacks;
    this.snackDetails = snackDetails;
    this.toppingSelections = toppingSelections;
    this.menuItemId = menuItemId;
    this.sizeCode = sizeCode;
    this.itemIDSub = itemIDSub;

    if (mealData) {
      this.mealData = mealData;
      this.mealName = mealData.mealName;
      this.mealPrice = mealData.mealPrice;
      this.mealToppingList = mealData.mealToppingList;
      this.mealToppingPrice = mealData.mealToppingPrice;
      this.mealDrink = mealData.mealDrink;
      this.mealDrinkCode = mealData.mealDrinkCode;
      this.mealSnackNames = mealData.mealSnackNames;
      this.mealSelections = mealData.mealSelections;
      this.mealId = mealData.mealId;
    }
    this.comboMealsData = comboMealsData;
  }
}

export interface APIResponseFlags {
  data: Array<{
    storeId: string;
    productCode: string;
    productImage: string;
    productName: string;
    productType: string;
    productDescription: string;
    flagName: string;
    flagType: string;
    flagProp: string;
    flagImage: string;
    startTime: string;
    endTime: string;
    active: string;
    flagTextProperty: string;
  }>;
  isLoading: boolean;
}
