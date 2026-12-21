"use client";

import React, {
  createContext,
  useReducer,
  useCallback,
  useEffect,
  useContext,
  useRef,
  type ReactNode,
} from "react";

export interface CartItem {
  id: string;
  menuItemId: string;
  name: string;
  price: number;
  quantity: number;
  sizeId?: string;
  sizeCode?: string;
  category?: string;
  bread?: string;
  secondBread?: string;
  cheeseOption?: string;
  vegetables?: string[];
  vegetableDetails?: Record<string, string>; // Store standard/extra info for vegetables
  sauce?: string;
  drink?: string;
  cookies?: string[];
  snacks?: string[];
  snackDetails?: Record<string, number>; // Store quantities for each snack
  remarks?: string;
  image?: string;
  toppingSelections?: Record<
    string,
    {
      selectedIds: string[];
      subtitles: Record<string, string>;
    }
  >;
  // Meal data fields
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
  };
  meal?: {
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
  };
}

export interface CartState {
  items: CartItem[];
  totalItems: number;
  subtotal: number;
}

type CartAction =
  | { type: "ADD_ITEM"; payload: CartItem }
  | {
      type: "UPDATE_ITEM";
      payload: { id: string; updates: Partial<CartItem> };
    }
  | { type: "REMOVE_ITEM"; payload: string }
  | { type: "UPDATE_QUANTITY"; payload: { id: string; quantity: number } }
  | { type: "CLEAR_CART" }
  | { type: "LOAD_CART"; payload: CartItem[] };

interface CartContextType {
  cart: CartState;
  addItem: (item: CartItem) => void;
  updateItem: (id: string, updates: Partial<CartItem>) => void;
  removeItem: (id: string) => void;
  updateQuantity: (id: string, quantity: number) => void;
  clearCart: () => void;
  getItemById: (id: string) => CartItem | undefined;
  getItemQuantity: (menuItemId: string) => number;
}

const CartContext = createContext<CartContextType | undefined>(undefined);

const CART_STORAGE_KEY = "shopping_cart";

const initialCartState: CartState = {
  items: [],
  totalItems: 0,
  subtotal: 0,
};

function calculateCartState(items: CartItem[]): CartState {
  const totalItems = items.reduce((sum, item) => sum + item.quantity, 0);
  const subtotal = items.reduce(
    (sum, item) => sum + item.price * item.quantity,
    0,
  );

  return {
    items,
    totalItems,
    subtotal,
  };
}

function cartReducer(state: CartState, action: CartAction): CartState {
  switch (action.type) {
    case "ADD_ITEM": {
      const newItems = [...state.items, action.payload];
      return calculateCartState(newItems);
    }

    case "UPDATE_ITEM": {
      const newItems = state.items.map((item) =>
        item.id === action.payload.id
          ? { ...item, ...action.payload.updates }
          : item,
      );
      return calculateCartState(newItems);
    }

    case "REMOVE_ITEM": {
      const newItems = state.items.filter((item) => item.id !== action.payload);
      return calculateCartState(newItems);
    }

    case "UPDATE_QUANTITY": {
      const newItems = state.items.map((item) =>
        item.id === action.payload.id
          ? { ...item, quantity: action.payload.quantity }
          : item,
      );
      return calculateCartState(newItems);
    }

    case "CLEAR_CART": {
      return calculateCartState([]);
    }

    case "LOAD_CART": {
      return calculateCartState(action.payload);
    }

    default:
      return state;
  }
}

export function CartProvider({ children }: { children: ReactNode }) {
  const [cart, dispatch] = useReducer(cartReducer, initialCartState);
  const isLoaded = useRef(false);

  // Load from localStorage on mount
  useEffect(() => {
    try {
      const stored = localStorage.getItem(CART_STORAGE_KEY);
      if (stored) {
        const items = JSON.parse(stored) as CartItem[];
        dispatch({ type: "LOAD_CART", payload: items });
      }
    } catch (error) {
      console.error("Failed to load cart from localStorage:", error);
      // Gracefully handle parse errors by keeping initial state
    }
    isLoaded.current = true;
  }, []);

  // Save to localStorage whenever cart changes (only after initial load)
  useEffect(() => {
    if (!isLoaded.current) return;
    try {
      localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(cart.items));
    } catch (error) {
      console.error("Failed to save cart to localStorage:", error);
    }
  }, [cart.items]);

  const addItem = useCallback((item: CartItem) => {
    dispatch({ type: "ADD_ITEM", payload: item });
  }, []);

  const updateItem = useCallback((id: string, updates: Partial<CartItem>) => {
    dispatch({ type: "UPDATE_ITEM", payload: { id, updates } });
  }, []);

  const removeItem = useCallback((id: string) => {
    dispatch({ type: "REMOVE_ITEM", payload: id });
  }, []);

  const updateQuantity = useCallback((id: string, quantity: number) => {
    if (quantity <= 0) {
      dispatch({ type: "REMOVE_ITEM", payload: id });
    } else {
      dispatch({ type: "UPDATE_QUANTITY", payload: { id, quantity } });
    }
  }, []);

  const clearCart = useCallback(() => {
    dispatch({ type: "CLEAR_CART" });
    localStorage.removeItem(CART_STORAGE_KEY);
  }, []);

  const getItemById = useCallback(
    (id: string): CartItem | undefined => {
      return cart.items.find((item) => item.id === id);
    },
    [cart.items],
  );

  const getItemQuantity = useCallback(
    (menuItemId: string): number => {
      return cart.items
        .filter((item) => item.menuItemId === menuItemId)
        .reduce((sum, item) => sum + item.quantity, 0);
    },
    [cart.items],
  );

  const value: CartContextType = {
    cart,
    addItem,
    updateItem,
    removeItem,
    updateQuantity,
    clearCart,
    getItemById,
    getItemQuantity,
  };

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartContextType {
  const context = useContext(CartContext);
  if (context === undefined) {
    throw new Error("useCart must be used within a CartProvider");
  }
  return context;
}
