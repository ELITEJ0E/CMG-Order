import { MixRowData } from '../Sales';
export type ItemMixData = {
readonly outlets: ItemPlaceRowData[],
readonly regions: ItemPlaceRowData[],
readonly orderTypes: MixRowData[],
readonly channels: MixRowData[],
readonly dayparts: MixRowData[],
};
export type ItemPlaceRowData = {
readonly key: string,
readonly label: string,
readonly netSales: number,
readonly sharePct: number,
readonly overallSharePct: number,
};
export type MenuEngineeringData = {
readonly items: MenuEngineeringItemData[],
readonly menu: MenuEngineeringThresholdData | null,
readonly categories: Record<string, MenuEngineeringThresholdData>,
};
export type MenuEngineeringItemData = {
readonly key: string,
readonly name: string,
readonly category: string,
readonly subcategory: string,
readonly units: number,
readonly grossProfit: number,
readonly profitPerUnit: number,
readonly grossProfitChangePct: number | null,
readonly menu: MenuEngineeringPlacementData,
readonly inCategory: MenuEngineeringPlacementData,
};
export type MenuEngineeringPlacementData = {
readonly unitSharePct: number,
readonly quadrant: MenuQuadrant,
};
export type MenuEngineeringThresholdData = {
readonly itemCount: number,
readonly unitSharePct: number,
readonly profitPerUnit: number,
};
export type MenuItemData = {
readonly code: string,
readonly name: string,
readonly category: string,
readonly subcategory: string,
readonly itemType: string | null,
readonly listPrice: number | null,
};
export type MenuLedgerRowData = {
readonly key: string,
readonly name: string,
readonly category: string | null,
readonly subcategory: string | null,
readonly itemType: string | null,
readonly itemCount: number | null,
readonly units: number,
readonly netSales: number,
readonly grossProfit: number,
readonly grossMarginPct: number | null,
readonly unitSharePct: number,
readonly salesSharePct: number,
readonly profitSharePct: number,
readonly previousNetSales: number | null,
readonly previousGrossProfit: number | null,
readonly changePct: number | null,
readonly grossProfitChangePct: number | null,
};
export type MenuMoverRowData = {
readonly key: string,
readonly name: string,
readonly category: string,
readonly subcategory: string,
readonly units: number,
readonly unitSharePct: number,
readonly unitShareChangePts: number,
readonly unitsChangePct: number | null,
};
export type MenuQuadrant = 'star' | 'plowhorse' | 'puzzle' | 'dog';
export type TopItemRowData = {
readonly key: string,
readonly name: string,
readonly category: string,
readonly subcategory: string,
readonly rank: number,
readonly units: number,
readonly sharePct: number,
readonly previousRank: number | null,
};
export type TopItemsOutletRowData = {
readonly key: string,
readonly name: string,
readonly topUnits: number,
readonly sharePct: number,
readonly previousSharePct: number | null,
};
export type UnitEconomicsData = {
readonly price: number | null,
readonly recipeCost: number | null,
readonly profit: number | null,
readonly foodCostPct: number | null,
};
