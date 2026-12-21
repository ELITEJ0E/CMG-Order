// Base URL for the API
export const API_BASE_URL = process.env.NEXT_PUBLIC_API_URL;

// Specific API endpoints
export const API_ENDPOINTS = {
  menu: `${API_BASE_URL}/Menu`,
  order: `${API_BASE_URL}/Order`,
  auth: `${API_BASE_URL}/Authentication`,
  session: `${API_BASE_URL}/Session`,
  customer: `${API_BASE_URL}/Customer`,
};

export const getCategories = (storeid: string, lang: string) =>
  `${API_ENDPOINTS.menu}/GetCategory?language=${lang}&storeid=${storeid}`;
export const getOTPCode = (phonenumber: string) =>
  `${API_ENDPOINTS.auth}/GetCode?phoneNumber=${phonenumber}`;
export const sendCode = (phonenumber: string, otp: string) =>
  `${API_ENDPOINTS.auth}/SendCode?phoneNumber=${phonenumber}&otp=${otp}`;

export const getTempSession = (orderDate: string) =>
  `${API_ENDPOINTS.session}/getTempSession?date=${orderDate}`;
export const getOrderID = () => `${API_ENDPOINTS.session}/CreateSession`;

export const addItems = (
  orderID: string,
  orderDate: string,
  menuGroup: string,
  itemID: string,
  toppingList: string,
  toppingPrice: number,
  itemQty: number,
  itemPrice: number,
  sizeID: string,
  specialInstruction: string,
  PackagingItemGroup: string,
  PackagingItemCode: string,
  PackagingItemPrice: number,
  PackagingItemSizeID: string
) =>
  `${API_ENDPOINTS.order}/AddItem?orderID=${orderID}&orderDate=${orderDate}&menuGroup=${menuGroup}&itemID=${itemID}&toppingList=${toppingList}&toppingPrice=${toppingPrice}&itemQty=${itemQty}&itemPrice=${itemPrice}&sizeID=${sizeID}&specialInstruction=${specialInstruction}&PackagingItemGroup=${PackagingItemGroup}&PackagingItemCode=${PackagingItemCode}&PackagingItemPrice=${PackagingItemPrice}&PackagingItemSizeID=${PackagingItemSizeID}`;

export const getOrderQty = (orderID: string, orderDate: string) =>
  `${API_ENDPOINTS.order}/GetOrderQty?orderID=${orderID}&orderDate=${orderDate}`;
export const getOrderSummary = (orderID: string, orderDate: string) =>
  `${API_ENDPOINTS.order}/GetOrderSummary?orderID=${orderID}&orderDate=${orderDate}`;
export const getOrderTotal = (orderID: string, orderDate: string) =>
  `${API_ENDPOINTS.order}/GetOrderTotal?orderID=${orderID}&orderDate=${orderDate}`;
export const sendToKitchen = (
  storeIP: string,
  orderID: string,
  orderDate: string,
  session: string,
  phoneNumber: string,
  emailAdd: string,
  memberShipType: string,
  orderType: string
) =>
  `${API_ENDPOINTS.order}/GetBYODAddItems?storeIP=${storeIP}&orderID=${orderID}&orderDate=${orderDate}&session=${session}&phoneNumber=${phoneNumber}&emailAdd=${emailAdd}&memberShipType=${memberShipType}&orderType=${orderType}`;
export const sendOrderIntegration = (
  sessionID: string,
  orderDate: string,
  storeID: string
) =>
  `${API_ENDPOINTS.order}/SubmitOrder?sessionID=${sessionID}&orderDate=${orderDate}&storeID=${storeID}`;
export const getLoyaltyAccount = (phoneNumber: string) =>
  `${API_ENDPOINTS.customer}/GetAcc?phone=${phoneNumber}`;
