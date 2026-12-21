export interface UserProfile {
  name: string;
  points: number;
  walletAmount: string;
  profileCompletion: number;
  avatar: string;
}

export interface CarouselImage {
  src: string;
  alt: string;
}

export interface Tab {
  id: string;
  label: string;
}

export interface FoodItem {
  id: number;
  image: string;
  category: string;
  name: string;
  rating: number;
  price: number;
}

export interface Category {
  id: string;
  name: string;
  image: string;
}

export const userProfile: UserProfile = {
  name: "Lucy Lim",
  points: 100,
  walletAmount: "100.00",
  profileCompletion: 20,
  avatar: "/images/HomeProfileCharacter.png",
};

export const carouselImages: CarouselImage[] = [
  {
    src: "/images/Slider_1.svg",
    alt: "Madam Kwan's 25 Years Anniversary Flash Sales",
  },
  {
    src: "/images/Slider_2.svg",
    alt: "Deal Extended For 2 Weeks",
  },
  {
    src: "/images/Slider_3.svg",
    alt: "Syioknya Full Day Set",
  },
  {
    src: "/images/Slider_4.svg",
    alt: "Buy One Get One",
  },
  {
    src: "/images/Slider_5.svg",
    alt: "Super Delicious Food Menu",
  },
];

export const tabs: Tab[] = [
  { id: "top-ratings", label: "Top Rated" },
  { id: "signature", label: "Signature" },
  { id: "best-seller", label: "Best Seller" },
];

export const topRatingsItems: FoodItem[] = [
  {
    id: 1,
    image: "/images/HomeFruitRojak.png",
    category: "topRatings",
    name: "Fruit Rojak",
    rating: 4.8,
    price: 22.82,
  },
  {
    id: 2,
    image: "/images/HomeFruitRojak.png",
    category: "topRatings",
    name: "Fruit Rojak",
    rating: 4.8,
    price: 22.82,
  },
  {
    id: 3,
    image: "/images/HomeFruitRojak.png",
    category: "topRatings",
    name: "Fruit Rojak",
    rating: 4.8,
    price: 22.82,
  },
  {
    id: 4,
    image: "/images/HomeFruitRojak.png",
    category: "topRatings",
    name: "Fruit Rojak",
    rating: 4.8,
    price: 22.82,
  },
  {
    id: 5,
    image: "/images/HomeSatay.png",
    category: "signature",
    name: "Malaysian Satay",
    rating: 4.8,
    price: 23.95,
  },
  {
    id: 6,
    image: "/images/HomeSatay.png",
    category: "signature",
    name: "Malaysian Satay",
    rating: 4.8,
    price: 23.95,
  },
  {
    id: 7,
    image: "/images/HomeSatay.png",
    category: "signature",
    name: "Malaysian Satay",
    rating: 4.8,
    price: 23.95,
  },
  {
    id: 8,
    image: "/images/HomeSatay.png",
    category: "signature",
    name: "Malaysian Satay",
    rating: 4.8,
    price: 23.95,
  },
  {
    id: 9,
    image: "/images/MenuOtakOtak.jpeg",
    category: "bestSeller",
    name: "Otak-Otak",
    rating: 4.2,
    price: 26.78,
  },
  {
    id: 10,
    image: "/images/MenuOtakOtak.jpeg",
    category: "bestSeller",
    name: "Otak-Otak",
    rating: 4.2,
    price: 26.78,
  },
  {
    id: 11,
    image: "/images/MenuOtakOtak.jpeg",
    category: "bestSeller",
    name: "Otak-Otak",
    rating: 4.2,
    price: 26.78,
  },
  {
    id: 12,
    image: "/images/MenuOtakOtak.jpeg",
    category: "bestSeller",
    name: "Otak-Otak",
    rating: 4.2,
    price: 26.78,
  },
];

export const foodItems: FoodItem[] = [
  {
    id: 1,
    category: "appetizer",
    name: "Fruit Rojak",
    price: 22.82,
    image: "/images/MenuRojak.jpeg",
    rating: 4.2,
  },
  {
    id: 2,
    category: "appetizer",
    name: "Malaysian Satay",
    price: 23.95,
    image: "/images/MenuSatay.jpeg",
    rating: 4.5,
  },
  {
    id: 3,
    category: "appetizer",
    name: "Madams Starters For 2",
    price: 34.9,
    image: "/images/MenuMadamStarter2.jpeg",
    rating: 4.3,
  },
  {
    id: 4,
    category: "appetizer",
    name: "Otak-Otak",
    price: 26.78,
    image: "/images/MenuOtakOtak.jpeg",
    rating: 4.0,
  },
  {
    id: 5,
    category: "dessert",
    name: "Cream Of Mushroom Soup",
    price: 15.84,
    image: "/images/MenuMushroomSoup.jpeg",
    rating: 3.9,
  },
  {
    id: 6,
    category: "rice",
    name: "Nasi Lemak",
    price: 18.5,
    image: "/images/MenuRojak.jpeg",
    rating: 4.6,
  },
  {
    id: 7,
    category: "rice",
    name: "Chicken Rice",
    price: 16.9,
    image: "/images/MenuRojak.jpeg",
    rating: 4.1,
  },
  {
    id: 8,
    category: "noodle",
    name: "Char Kway Teow",
    price: 20.5,
    image: "/images/MenuRojak.jpeg",
    rating: 4.4,
  },
  {
    id: 9,
    category: "noodle",
    name: "Hokkien Mee",
    price: 19.8,
    image: "/images/MenuRojak.jpeg",
    rating: 4.3,
  },
  {
    id: 10,
    category: "meat",
    name: "Rendang Beef",
    price: 28.9,
    image: "/images/MenuRojak.jpeg",
    rating: 4.7,
  },
];

export const categories: Category[] = [
  { id: "appetizer", name: "Appetizer", image: "/images/NavAppetizer.svg" },
  { id: "rice", name: "Rice", image: "/images/NavRice.svg" },
  { id: "noodle", name: "Noodle", image: "/images/NavNoodles.svg" },
  { id: "meat", name: "Meat & Seafood", image: "/images/NavMeatSeafood.svg" },
  { id: "vegetable", name: "Vegetable", image: "/images/NavVegetable.svg" },
  { id: "cont", name: "Cont & Kiddos", image: "/images/NavContKiddos.svg" },
  { id: "dessert", name: "Dessert", image: "/images/NavDessert.svg" },
  { id: "beverage", name: "Beverage", image: "/images/NavBeverage.svg" },
  { id: "addon", name: "Add-ons", image: "/images/NavAddOn.svg" },
];
