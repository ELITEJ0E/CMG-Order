export interface Product {
  image: string;
  name: string;
  productCode: string;
  productImage: string;
  desc: string;
  type: string;
  id: string;
  tierNo: number;
  price: number;
  category: string;
  sizeID: string;
  sizeName: string;
}

export type APIResponseFlags = {
  data: Array<{
    storeId: string;
    productCode: string;
    productName: string;
    productImage: string;
    flagName: string;
    flagType: string;
    flagProp: string;
    flagImage: string;
    startTime: string;
    endTime: string;
    active: string;
  }>;
};
