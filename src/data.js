const img = (id) =>
  /^https?:\/\//i.test(id || "")
    ? id.replaceAll("&", "&amp;").replaceAll('"', "&quot;").replaceAll("<", "%3C").replaceAll(">", "%3E")
    : id ? "/assets/" + id + ".webp" : "/assets/beely-food-placeholder.svg";

const noodles = [
  {
    id: "n26",
    code: "N26",
    name: "Prawn Wantan Hor Fun",
    local: "爆虾云吞怡保河粉（4粒）",
    description:
      "Silky Ipoh rice noodles with four plump prawn wantans in a clear, savoury broth.",
    price: 15.9,
    category: "Hor Fun",
    image: "n26",
    labels: ["Bestseller", "Contains seafood"],
    popular: true,
    options: [
      {
        id: "noodle",
        title: "Choose your noodles",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "horfun", name: "Hor fun" },
          { id: "wantan", name: "Wantan mee" },
          { id: "mee", name: "Yellow mee" },
          { id: "meehon", name: "Mee hoon" },
          { id: "lou", name: "Lou shu fen" },
        ],
      },
      {
        id: "extras",
        title: "Make it extra good",
        min: 0,
        max: 3,
        choices: [
          { id: "wantan2", name: "Extra prawn wantan", price: 3.5 },
          { id: "egg", name: "Poached egg", price: 2 },
          { id: "fishcake", name: "Fish cake", price: 2.5 },
        ],
      },
    ],
  },
  {
    id: "n24",
    code: "N24",
    name: "Chicken & Prawn Hor Fun",
    local: "鲜虾鸡腿鸡丝怡保河粉",
    description:
      "Shredded chicken, a tender drumstick and fresh prawns over silky Ipoh noodles.",
    price: 13.9,
    category: "Hor Fun",
    image: "n24",
    labels: ["Popular", "Contains seafood"],
    popular: true,
    options: [
      {
        id: "noodle",
        title: "Choose your noodles",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "horfun", name: "Hor fun" },
          { id: "wantan", name: "Wantan mee" },
          { id: "mee", name: "Yellow mee" },
          { id: "meehon", name: "Mee hoon" },
        ],
      },
    ],
  },
  {
    id: "n02",
    code: "N02",
    name: "Ipoh Curry Mee",
    local: "怡保古早味咖哩面（汤）",
    description:
      "A soulful coconut curry broth, simmered slowly with fragrant Nanyang spices.",
    price: 14.8,
    category: "Noodles",
    image: "n02",
    labels: ["House favourite", "Spicy"],
    popular: true,
    options: [
      {
        id: "style",
        title: "Soup or dry",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "soup", name: "Curry soup" },
          { id: "dry", name: "Dry curry" },
        ],
      },
      {
        id: "heat",
        title: "Spice level",
        min: 1,
        max: 1,
        choices: [
          { id: "mild", name: "Mild" },
          { id: "medium", name: "Medium" },
          { id: "hot", name: "Hot" },
        ],
      },
    ],
  },
  {
    id: "n10",
    code: "N10",
    name: "Ipoh Fried Stuffed Tofu Noodles",
    local: "怡保炸料粉（干）",
    description:
      "Crispy stuffed tofu and handmade bites tossed in our signature sauce.",
    price: 12.8,
    category: "Noodles",
    image: "n10",
    labels: ["Staff pick"],
    options: [
      {
        id: "noodle",
        title: "Choose your noodles",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "hakka", name: "Hakka mee" },
          { id: "meehon", name: "Mee hoon" },
          { id: "horfun", name: "Hor fun" },
          { id: "lou", name: "Lou shu fen" },
        ],
      },
      {
        id: "extras",
        title: "Add a little extra",
        max: 2,
        choices: [
          { id: "tofu", name: "Extra stuffed tofu", price: 3 },
          { id: "friedwantan", name: "Fried wantan", price: 2.5 },
        ],
      },
    ],
  },
  {
    id: "r01",
    code: "R01",
    name: "Classic Nasi Lemak",
    local: "经典椰浆饭",
    description:
      "Fragrant coconut rice with sambal, cucumber, peanuts and crispy anchovies.",
    price: 10.9,
    category: "Rice & Nasi Lemak",
    image: "r01",
    labels: ["Local classic", "Contains peanuts"],
    options: [
      {
        id: "protein",
        title: "Choose your protein",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "original", name: "Original" },
          { id: "crispy", name: "Crispy chicken", price: 6 },
          { id: "rendang", name: "Chicken rendang", price: 7 },
          { id: "egg", name: "Fried egg", price: 2 },
        ],
      },
      {
        id: "sambal",
        title: "Sambal",
        min: 1,
        max: 1,
        choices: [
          { id: "side", name: "On the side" },
          { id: "extra", name: "Extra sambal", price: 1 },
        ],
      },
    ],
  },
  {
    id: "s05",
    code: "S05",
    name: "Prawn Wantan Delight",
    local: "爆虾云吞（5粒）",
    description:
      "Five freshly made prawn wantans with your choice of dipping sauce.",
    price: 10.9,
    category: "Sides & Snacks",
    image: "s05",
    labels: ["Made fresh", "Contains seafood"],
    options: [
      {
        id: "dip",
        title: "Dipping sauce",
        min: 1,
        max: 1,
        choices: [
          { id: "chilli", name: "Chilli soy" },
          { id: "sweet", name: "Sweet chilli" },
        ],
      },
    ],
  },
  {
    id: "d01",
    code: "D01",
    name: "Kopi C",
    local: "咖啡 C",
    description:
      "Smooth local coffee with evaporated milk. Just how you like it.",
    price: 4.2,
    category: "Drinks",
    image: "d01",
    labels: ["Kopitiam favourite"],
    options: [
      {
        id: "serve",
        title: "Serve it",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "hot", name: "Hot" },
          { id: "iced", name: "Iced", price: 0.6 },
        ],
      },
      {
        id: "sweet",
        title: "Sweetness",
        min: 1,
        max: 1,
        choices: [
          { id: "less", name: "Less sweet" },
          { id: "normal", name: "Normal" },
          { id: "extra", name: "Extra sweet" },
        ],
      },
    ],
  },
  {
    id: "d04",
    code: "D04",
    name: "Teh Tarik",
    local: "拉茶",
    description: "Frothy pulled milk tea, brewed the Malaysian way.",
    price: 4.5,
    category: "Drinks",
    image: "d04",
    labels: ["Local favourite"],
    options: [
      {
        id: "serve",
        title: "Serve it",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "hot", name: "Hot" },
          { id: "iced", name: "Iced", price: 0.6 },
        ],
      },
    ],
  },
];

const firebird = [
  {
    id: "f01",
    code: "F01",
    name: "Chargrilled Chicken Plate",
    local: "烤鸡拼盘",
    description: "Flame-grilled chicken, two sides and our bright house sauce.",
    price: 22.9,
    category: "Grill & Roast",
    image: "f01",
    labels: ["Bestseller", "Gluten free option"],
    popular: true,
    options: [
      {
        id: "quarter",
        title: "Choose your portion",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "quarter", name: "Quarter chicken" },
          { id: "half", name: "Half chicken", price: 12 },
        ],
      },
      {
        id: "heat",
        title: "Pick your heat",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "lemon", name: "Lemon & herb" },
          { id: "mild", name: "Mild" },
          { id: "hot", name: "Hot" },
        ],
      },
      {
        id: "sides",
        title: "Choose two sides",
        required: true,
        min: 2,
        max: 2,
        choices: [
          { id: "chips", name: "Peri chips" },
          { id: "rice", name: "Spiced rice" },
          { id: "slaw", name: "Creamy slaw" },
          { id: "corn", name: "Charred corn" },
        ],
      },
    ],
  },
  {
    id: "f02",
    code: "F02",
    name: "Smoky Chicken Rice Bowl",
    local: "香烤鸡肉饭",
    description:
      "Charred chicken, warm grains, crisp greens and smoky pepper dressing.",
    price: 16.9,
    category: "Rice Bowls",
    image: "f02",
    labels: ["Popular", "High protein"],
    popular: true,
    options: [
      {
        id: "protein",
        title: "Choose your protein",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "chicken", name: "Chargrilled chicken" },
          { id: "halloumi", name: "Grilled halloumi", price: 3 },
        ],
      },
      {
        id: "sauce",
        title: "Sauce on the side?",
        min: 1,
        max: 1,
        choices: [
          { id: "side", name: "Yes please" },
          { id: "mixed", name: "Mix it in" },
        ],
      },
    ],
  },
  {
    id: "f03",
    code: "F03",
    name: "Crispy Chicken Burger",
    local: "脆皮鸡肉汉堡",
    description:
      "Crunchy chicken, pickles, slaw and house mayo in a toasted bun.",
    price: 17.5,
    category: "Burgers",
    image: "f03",
    labels: ["Staff pick"],
    options: [
      {
        id: "extras",
        title: "Add to your burger",
        max: 3,
        choices: [
          { id: "cheese", name: "Cheddar", price: 2 },
          { id: "avo", name: "Avocado", price: 3.5 },
          { id: "egg", name: "Fried egg", price: 2 },
        ],
      },
    ],
  },
  {
    id: "f04",
    code: "F04",
    name: "Charred Corn Ribs",
    local: "炭烤玉米肋排",
    description:
      "Sweet corn, charred at the edges and finished with lime salt.",
    price: 8.9,
    category: "Sides",
    image: "f04",
    labels: ["Vegetarian", "Gluten free"],
    popular: true,
    options: [
      {
        id: "dip",
        title: "Add a dip",
        max: 1,
        choices: [
          { id: "pepper", name: "Smoky pepper mayo", price: 1.5 },
          { id: "lime", name: "Lime yoghurt", price: 1.5 },
        ],
      },
    ],
  },
  {
    id: "f05",
    code: "F05",
    name: "Iced Lemon Tea",
    local: "冰柠檬茶",
    description: "Freshly brewed black tea, lemon and just enough sweetness.",
    price: 5.5,
    category: "Drinks",
    image: "f05",
    labels: ["Freshly brewed"],
    options: [
      {
        id: "sweet",
        title: "Sweetness",
        min: 1,
        max: 1,
        choices: [
          { id: "less", name: "Less sweet" },
          { id: "normal", name: "Normal" },
        ],
      },
    ],
  },
];

const green = [
  {
    id: "g01",
    code: "G01",
    name: "Avocado Harvest Bowl",
    local: "牛油果丰收碗",
    description:
      "Avocado, warm grains, edamame, pickled greens and sesame crunch.",
    price: 17.9,
    category: "Signature Bowls",
    image: "g01",
    labels: ["Bestseller", "Vegetarian"],
    popular: true,
    options: [
      {
        id: "base",
        title: "Choose your base",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "brownrice", name: "Brown rice" },
          { id: "quinoa", name: "Quinoa", price: 2 },
          { id: "greens", name: "Mixed greens" },
        ],
      },
      {
        id: "protein",
        title: "Add a protein",
        max: 1,
        choices: [
          { id: "tofu", name: "Sesame tofu", price: 3 },
          { id: "chicken", name: "Lemongrass chicken", price: 5 },
        ],
      },
      {
        id: "dressing",
        title: "Dressing",
        min: 1,
        max: 1,
        choices: [
          { id: "sesame", name: "Ginger sesame" },
          { id: "lime", name: "Lime miso" },
        ],
      },
    ],
  },
  {
    id: "g02",
    code: "G02",
    name: "Ginger Sesame Tofu Bowl",
    local: "姜香芝麻豆腐碗",
    description:
      "Golden tofu, crunchy vegetables and ginger sesame dressing over rice.",
    price: 15.9,
    category: "Signature Bowls",
    image: "g02",
    labels: ["Popular", "Vegan"],
    popular: true,
    options: [
      {
        id: "base",
        title: "Choose your base",
        required: true,
        min: 1,
        max: 1,
        choices: [
          { id: "brownrice", name: "Brown rice" },
          { id: "quinoa", name: "Quinoa", price: 2 },
          { id: "greens", name: "Mixed greens" },
        ],
      },
    ],
  },
  {
    id: "g03",
    code: "G03",
    name: "Crisp Garden Wrap",
    local: "清爽田园卷",
    description:
      "Roasted vegetables, greens and creamy hummus in a toasted wrap.",
    price: 13.9,
    category: "Wraps",
    image: "g03",
    labels: ["Vegetarian"],
    popular: true,
    options: [
      {
        id: "extras",
        title: "Add a little more",
        max: 2,
        choices: [
          { id: "avo", name: "Avocado", price: 3.5 },
          { id: "halloumi", name: "Halloumi", price: 4 },
        ],
      },
    ],
  },
  {
    id: "g04",
    code: "G04",
    name: "Seasonal Greens Salad",
    local: "时令蔬菜沙拉",
    description:
      "Market greens, crisp cucumber, toasted seeds and lemon herb dressing.",
    price: 12.9,
    category: "Salads",
    image: "g04",
    labels: ["Vegan", "Gluten free"],
    options: [
      {
        id: "protein",
        title: "Add protein",
        max: 1,
        choices: [
          { id: "tofu", name: "Sesame tofu", price: 3 },
          { id: "chicken", name: "Lemongrass chicken", price: 5 },
        ],
      },
    ],
  },
  {
    id: "g05",
    code: "G05",
    name: "Cold Brew Oat Latte",
    local: "燕麦冷萃拿铁",
    description: "Slow-steeped coffee with silky oat milk, served over ice.",
    price: 7.5,
    category: "Drinks",
    image: "g05",
    labels: ["Plant based"],
    options: [
      {
        id: "sweet",
        title: "Sweetness",
        min: 1,
        max: 1,
        choices: [
          { id: "none", name: "Unsweetened" },
          { id: "normal", name: "Lightly sweet" },
        ],
      },
    ],
  },
];

const beelyMenu = [
  {
    id: "nasi-kandar",
    code: "M01",
    name: "Nasi Kandar Set",
    local: "Nasi Kandar Set",
    description: "Rice, curry, choice of 1 protein",
    price: 12.9,
    category: "Mains",
    image: "beely-dish-1",
    labels: [],
    popular: true,
    options: [
      {
        id: "rice",
        title: "Rice",
        required: true,
        min: 1,
        max: 1,
        choices: [
          {
            id: "white",
            name: "White rice",
          },
          {
            id: "biryani",
            name: "Biryani rice",
          },
        ],
      },
      {
        id: "protein",
        title: "Protein",
        required: true,
        min: 1,
        max: 1,
        choices: [
          {
            id: "chicken",
            name: "Chicken",
          },
          {
            id: "fish",
            name: "Fish",
          },
        ],
      },
      {
        id: "spice",
        title: "Spice",
        required: false,
        min: 0,
        max: 1,
        choices: [
          {
            id: "mild",
            name: "Mild spice",
          },
          {
            id: "medium",
            name: "Medium spice",
          },
          {
            id: "hot",
            name: "Hot spice",
          },
        ],
      },
    ],
  },
  {
    id: "ayam-goreng",
    code: "M02",
    name: "Ayam Goreng Berempah",
    local: "Ayam Goreng Berempah",
    description: "Deep-fried spiced chicken",
    price: 8.2,
    category: "Mains",
    image: "beely-dish-2",
    labels: [],
    popular: true,
    options: [
      {
        id: "cut",
        title: "Chicken cut",
        required: false,
        min: 0,
        max: 1,
        choices: [
          {
            id: "thigh",
            name: "Thigh",
          },
          {
            id: "drumstick",
            name: "Drumstick",
          },
        ],
      },
      {
        id: "seasoning",
        title: "Seasoning",
        required: false,
        min: 0,
        max: 1,
        choices: [
          {
            id: "original",
            name: "Original seasoning",
          },
          {
            id: "spicy",
            name: "Spicy seasoning",
          },
        ],
      },
    ],
  },
  {
    id: "mee-goreng",
    code: "M03",
    name: "Mee Goreng Mamak",
    local: "Mee Goreng Mamak",
    description: "Stir-fried noodles, egg, veg",
    price: 8.9,
    category: "Mains",
    image: "beely-dish-3",
    labels: [],
    popular: true,
    options: [
      {
        id: "egg",
        title: "Add egg",
        required: false,
        min: 0,
        max: 1,
        choices: [
          {
            id: "egg",
            name: "Egg",
          },
          {
            id: "no-egg",
            name: "No egg",
          },
        ],
      },
      {
        id: "spice",
        title: "Spice",
        required: false,
        min: 0,
        max: 1,
        choices: [
          {
            id: "mild",
            name: "Mild spice",
          },
          {
            id: "medium",
            name: "Medium spice",
          },
          {
            id: "hot",
            name: "Hot spice",
          },
        ],
      },
    ],
  },
  {
    id: "roti-canai",
    code: "M04",
    name: "Roti Canai + Dhal",
    local: "Roti Canai + Dhal",
    description: "Flaky flatbread, lentil curry",
    price: 4.5,
    category: "Mains",
    image: "beely-dish-4",
    labels: ["Vegetarian"],
    popular: true,
    options: [],
  },
  {
    id: "nasi-lemak",
    code: "M05",
    name: "Nasi Lemak Special",
    local: "Nasi Lemak Special",
    description: "Coconut rice, sambal, egg, ikan bilis",
    price: 11.9,
    category: "Mains",
    image: "beely-dish-5",
    labels: [],
    popular: true,
    options: [],
  },
  {
    id: "char-kuey-teow",
    code: "M06",
    name: "Char Kuey Teow",
    local: "Char Kuey Teow",
    description: "Wok-fried flat noodles, prawns",
    price: 11.5,
    category: "Mains",
    image: "",
    labels: [],
    popular: true,
    options: [],
  },
  {
    id: "laksa",
    code: "M07",
    name: "Laksa Penang",
    local: "Laksa Penang",
    description: "Sour fish broth, rice noodles",
    price: 10.9,
    category: "Mains",
    image: "",
    labels: [],
    popular: true,
    options: [],
  },
  {
    id: "satay-ayam",
    code: "M08",
    name: "Satay Ayam",
    local: "Satay Ayam",
    description: "Six sticks, peanut sauce",
    price: 12.0,
    category: "Mains",
    image: "",
    labels: [],
    popular: true,
    options: [],
  },
];

const referenceStores = [
  ["nasi-kandar-express", "Nasi Kandar Express", "Kari points", "#2F6B3A"],
  ["kopi-hana", "Kopi Hana", "Bean points", "#2F6B3A"],
  ["kari-house", "Kari House", "Kari points", "#B5445A"],
].map(([id, name, pointsName, logoColor]) => ({
  id,
  name,
  short: name,
  pointsName,
  logoColor,
  initial: id === "kopi-hana" ? "H" : name[0],
  cuisine: "Malaysian favourites",
  location: "Kuala Lumpur",
  heroImage: img("beely-dish-1"),
  heroTitle: name,
  heroText: "Menu",
  categories: ["Popular", "Mains"],
  defaultCategory: "Mains",
  outlets: [
    {
      id: id + "-bukit-bintang",
      name: "Bukit Bintang",
      address: "Bukit Bintang, Kuala Lumpur",
      hours: "11:00 am – 10:00 pm",
      prep: 20,
    },
  ],
  products: structuredClone(beelyMenu),
}));

export const brands = [
  ...referenceStores,
  {
    id: "yitcha",
    name: "Yitcha Kaw Kaw Kopitiam",
    short: "Yitcha",
    cuisine: "Ipoh kopitiam",
    initial: "Y",
    location: "Kota Damansara",
    heroImage: img("yitcha", 1400),
    heroTitle: "A little taste of home.",
    heroText: "Ipoh comfort, made fresh and served with a little extra heart.",
    categories: [
      "Popular",
      "Hor Fun",
      "Noodles",
      "Rice & Nasi Lemak",
      "Sides & Snacks",
      "Drinks",
    ],
    outlets: [
      {
        id: "yitcha-kd",
        name: "Kota Damansara",
        address: "Dataran Sunway, Kota Damansara",
        hours: "8:00 am – 10:00 pm",
        prep: 20,
      },
      {
        id: "yitcha-pj",
        name: "PJ Old Town",
        address: "Jalan 1/14, Petaling Jaya",
        hours: "8:00 am – 9:30 pm",
        prep: 25,
      },
    ],
    products: noodles,
  },
  {
    id: "firebird",
    name: "Firebird Grill House",
    short: "Firebird",
    cuisine: "Flame-grilled favourites",
    initial: "F",
    location: "Petaling Jaya",
    heroImage: img("firebird", 1400),
    heroTitle: "A little fire. A lot of flavour.",
    heroText: "Flame-grilled favourites, made your way and ready when you are.",
    categories: [
      "Popular",
      "Grill & Roast",
      "Rice Bowls",
      "Burgers",
      "Sides",
      "Drinks",
    ],
    outlets: [
      {
        id: "firebird-pj",
        name: "Petaling Jaya",
        address: "Jalan 17/45, Petaling Jaya",
        hours: "11:00 am – 10:00 pm",
        prep: 25,
      },
      {
        id: "firebird-kl",
        name: "Bangsar South",
        address: "The Sphere, Bangsar South",
        hours: "11:00 am – 10:30 pm",
        prep: 30,
      },
    ],
    products: firebird,
  },
  {
    id: "green-table",
    name: "Green Table Kitchen",
    short: "Green Table",
    cuisine: "Fresh bowls & wraps",
    initial: "G",
    location: "Kuala Lumpur",
    heroImage: img("green-table", 1400),
    heroTitle: "Fresh looks good on you.",
    heroText:
      "Bright bowls, thoughtful ingredients and a fresh start to your day.",
    categories: ["Popular", "Signature Bowls", "Wraps", "Salads", "Drinks"],
    outlets: [
      {
        id: "green-kl",
        name: "Bangsar",
        address: "Bangsar Village, Kuala Lumpur",
        hours: "9:00 am – 9:00 pm",
        prep: 15,
      },
      {
        id: "green-mont",
        name: "Mont Kiara",
        address: "Solaris Mont Kiara, Kuala Lumpur",
        hours: "9:00 am – 9:30 pm",
        prep: 20,
      },
    ],
    products: green,
  },
];

// Additional fictional outlets and dishes for the standalone catalogue only.
for (const brand of brands.filter(b => ["yitcha","firebird","green-table"].includes(b.id))) {
  for (const [suffix,name] of [["subang","Subang Jaya"],["puchong","Puchong"],["cheras","Cheras"]]) {
    brand.outlets.push({...brand.outlets[0], id:brand.id+"-demo-"+suffix, name, address:name+", Selangor / Kuala Lumpur"});
  }
  const extras = brand.id === "yitcha" ? [["Mee Goreng Mamak","Noodles",12.9],["Ayam Goreng Berempah","Rice & Nasi Lemak",16.9],["Iced Lemon Tea","Drinks",5.9]] : brand.id === "firebird" ? [["Spicy Chicken Burger","Burgers",18.9],["Herb Grilled Chicken","Grill & Roast",24.9],["Garlic Rice Bowl","Rice Bowls",17.9]] : [["Roasted Pumpkin Bowl","Signature Bowls",21.9],["Falafel Wrap","Wraps",17.9],["Garden Crunch Salad","Salads",16.9]];
  extras.forEach(([name,category,price],i)=>brand.products.push({id:brand.id+"-demo-food-"+i,code:"DEMO"+(i+1),name,local:name,category,price,description:"Freshly prepared "+name.toLowerCase()+".",image:({"yitcha":["beely-dish-2","beely-dish-3","d04"],"firebird":["f03","f01","f02"],"green-table":["g01","g03","g04"]}[brand.id] || [])[i],labels:[],options:[],popular:true}));
}
export const appConfig = {
  currency: "MYR",
  locale: "en-MY",
  brandRed: "#c91f32",
  serviceFee: 0,
  delivery: { base: 4, freeOver: 45 },
  coupons: {
    CMG10: { kind: "percent", value: 10, label: "10% off your order" },
    FREESHIP: { kind: "delivery", value: 0, label: "Free delivery" },
    WELCOME5: { kind: "amount", value: 5, label: "RM5 off RM25 or more" },
  },
  rewards: {
    pointsPerRm: 1,
    redeemEvery: 1000,
    redeemValue: 10,
    joinBonus: 1034,
  },
};

export function getBrand(id) {
  return brands.find((brand) => brand.id === id) || brands[0];
}
export function getProduct(brandId, productId) {
  return getBrand(brandId).products.find((product) => product.id === productId);
}
export function findOutlet(outletId) {
  if (outletId === "5ff695dec9468a001b7084ae") outletId = "yitcha-kd";
  for (const brand of brands) {
    const outlet = brand.outlets.find((x) => x.id === outletId);
    if (outlet) return { brand, outlet };
  }
  return null;
}
export const foodImage = img;
