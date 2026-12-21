import "./styles/globals.css";
import { Providers } from "./Provider";
import {
  Quicksand,
  Playfair_Display,
  Lora,
  Red_Hat_Text,
  Noto_Sans_SC,
  Noto_Sans_KR,
} from "next/font/google";
import type { Metadata } from "next";
import { cookies } from "next/headers";

const quicksand = Quicksand({
  subsets: ["latin"],
  display: "swap",
  variable: "--font-quicksand",
});

const playfair = Playfair_Display({
  subsets: ["latin"],
  variable: "--font-playfair",
});

const lora = Lora({
  subsets: ["latin"],
  variable: "--font-lora",
  style: ["normal", "italic"],
});

const redHatText = Red_Hat_Text({
  subsets: ["latin"],
  variable: "--font-redhat",
});

export const notoSansSC = Noto_Sans_SC({
  subsets: ["latin"],
  variable: "--font-noto-sc",
});

export const notoSansKR = Noto_Sans_KR({
  subsets: ["latin"],
  variable: "--font-noto-kr",
});

// export const metadata = {
//   title: "Madam Kwan Mini Program",
//   description: "Truly Malaysian Cuisine",
// };

export type ThemeResponse = {
  success: boolean;
  themeId: number;
  brand: string;
  primary: string;
  primaryForeground: string;
  secondary: string;
  secondaryForeground: string;
  tertiary: string;
  tertiaryForeground: string;
  quaternaryForeground: string;
  seoTitle: string;
  seoDescription: string;
  seoFavicon: string;
  seoImage: string;
  wheelColour: string;
  wheelIcon: string;
  wheelBackground: string;
  brandRoundIcon: string;
  pointIcon: string;
  walletIcon: string;
  voucherIcon: string;
  pickUpIcon: string;
  deliveryIcon: string;
  navActiveHomeIcon: string;
  navInactiveHomeIcon: string;
  navActiveMenuIcon: string;
  navInactiveMenuIcon: string;
  navActiveRewardsIcon: string;
  navInactiveRewardsIcon: string;
  navActiveOrderIcon: string;
  navInactiveOrderIcon: string;
  navActiveProfileIcon: string;
  navInactiveProfileIcon: string;
  receiptBrandIcon: string;
  otpBrandImage: string;
  cartIcon: string;
  reservationIcon: string;
  membershipGoldIcon: string;
  membershipSilverIcon: string;
  membershipBronzeIcon: string;
  mapPinIcon: string;
  dailyCheckinActiveIcon: string;
  dailyCheckinInactiveIcon: string;
  helpCenterPhoneNumber: string;
  homeBackgroundImage: string;
  qrIcon: string;
  logo: string;
  myProfileIcon: string;
  settingIcon: string;
  orderHistoryIcon: string;
  signUpImage: string;
  timeIcon: string;
  menuEditIcon: string;
  rewardsImage: string;
  mapPinInactiveIcon: string;
  faqIcon: string;
  phoneCallIcon: string;
  mobileIcon: string;
  googleMapIcon: string;
  wazeIcon: string;
  favoriteIcon: string;
  inviteFriendsIcon: string;
  welcomeAboardDiscountIcon: string;
  selectVoucherIcon: string;
  sliders: {
    slideId: number;
    name: string;
    imageUrl: string;
    themeId: number;
  }[];
  spinRewards: {
    spinRewardId: number;
    name: string;
    value: number; // Decimal is represented as number in TypeScript
    valueType: string; // Use a union for strict typing
    type: string; // Use a union for strict typing
    winningProbability: number;
    themeId: number;
  }[];
  faqs: {
    faqId: number;
    title: string;
    content: string;
    themeId: number;
  }[];
  membershipTiers: {
    membershipTierId: number;
    tier: string;
    tierIcon: string;
    membershipPrivileges: {
      membershipPrivilegesId: number;
      privilegesName: string;
      imageUrl: string;
      membershipTierId: number;
    }[];
    themeId: number;
  }[];
  currency: string;
  homeBannerImage: string;
  promoBannerImage: string;
  notAvailableImage: string;
};
// export type ThemeResponse = {
//   success: boolean;
//   data: {
//     themeId: number;
//     brand: string;
//     primary: string;
//     primaryForeground: string;
//     secondary: string;
//     secondaryForeground: string;
//     tertiary: string;
//     tertiaryForeground: string;
//     seoTitle: string;
//     seoDescription: string;
//     seoFavicon: string;
//     seoImage: string;
//     wheelColour: string;
//     brandRoundIcon: string;
//     pointIcon: string;
//     walletIcon: string;
//     pickUpIcon: string;
//     deliveryIcon: string;
//     navActiveHomeIcon: string;
//     navInactiveHomeIcon: string;
//     navActiveMenuIcon: string;
//     navInactiveMenuIcon: string;
//     navActiveRewardsIcon: string;
//     navInactiveRewardsIcon: string;
//     navActiveOrderIcon: string;
//     navInactiveOrderIcon: string;
//     navActiveProfileIcon: string;
//     navInactiveProfileIcon: string;
//     receiptBrandIcon: string;
//     otpBrandImage: string;
//     cartIcon: string;
//     reservationIcon: string;
//     membershipGoldIcon: string;
//     membershipSilverIcon: string;
//     membershipBronzeIcon: string;
//     mapPinIcon: string;
//     slider: {
//       slideId: number;
//       name: string;
//       imageUrl: string;
//       themeId: number;
//     }[];
//   };
// };

export async function generateViewport() {
  const cookieStore = await cookies();
  const themeCookie = cookieStore.get("theme");
  const theme = themeCookie ? themeCookie.value : "SUBWAY";
  const res = await fetch(
    `${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}`,
    {
      method: "GET",
      headers: {
        "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
      },
    },
  );
  const themeData = (await res.json()) as ThemeResponse;
  console.log(`${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}`);
  console.log("-0------themeDatam: ", themeData);

  // convert hsl  to hex
  const themeColorInHex = hslToHex(themeData.secondary);
  console.log("-0------themeDatam: ", themeColorInHex);

  return {
    width: "device-width",
    initialScale: 1,
    themeColor: themeData.secondary ? themeColorInHex : undefined,
  };
}

export async function generateMetadata(): Promise<Metadata> {
  const appEnv =
    process.env.NEXT_PUBLIC_APP_ENV ??
    process.env.APP_ENV ??
    process.env.VERCEL_ENV ??
    process.env.NEXT_PUBLIC_VERCEL_ENV;

  const isStaging =
    appEnv === "staging" ||
    appEnv === "stage" ||
    appEnv === "stg" ||
    appEnv === "preview" ||
    (process.env.NEXT_PUBLIC_EMP_API_URL?.includes("staging") ?? false);

  // Read theme from cookie
  const cookieStore = await cookies();
  const themeCookie = cookieStore.get("theme");
  const theme = themeCookie
    ? themeCookie.value
    : process.env.NEXT_PUBLIC_DEFAULT_THEME;
  // console.log("theme cookies: ", themeCookie);
  // console.log("theme cookies.value: ", themeCookie?.value);
  // console.log("theme: ", theme);

  // Fetch theme data
  const res = await fetch(
    `${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}`,
    {
      method: "GET",
      headers: {
        "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
      },
    },
  );

  const themeData = (await res.json()) as ThemeResponse;
  // console.log(`${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}`);
  // // optionally access and extend (rather than replace) parent metadata
  // // const previousImages = (await parent).openGraph?.images || [];
  // console.log("res: ", res);
  // console.log("themedata:", themeData);

  const pwaIcon = themeData.seoFavicon;

  return {
    title: themeData.seoTitle ?? "",
    description: themeData.seoDescription ?? "",

    openGraph: {
      title: themeData.seoTitle ?? "",
      description: themeData.seoDescription ?? "",
      images: [themeData.seoImage ?? undefined],
    },

    icons: {
      icon: themeData.seoFavicon ?? undefined,

      // iOS / Apple home screen icon
      apple: pwaIcon
        ? [{ url: pwaIcon, sizes: "180x180", type: "image/png" }]
        : undefined,
    },

    appleWebApp: {
      capable: true,
      title: themeData.seoTitle ?? "",
      statusBarStyle: "default",
    },

    ...(isStaging
      ? {
          robots: {
            index: false,
            follow: false,
            googleBot: {
              index: false,
              follow: false,
            },
          },
        }
      : {}),
  };
}

export default async function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const cookieStore = await cookies();
  const lang = cookieStore.get("lang")?.value ?? "en";

  const isChinese = lang.toLowerCase() === "cn" || lang.toLowerCase() === "zh";

  const isKorean = lang.toLowerCase() === "kr";

  const isStaging = process.env.NEXT_PUBLIC_APP_ENV === "stg";

  const isProd = process.env.NEXT_PUBLIC_APP_ENV === "prod";

  return (
    <html lang={lang} className="bg-[#F9F3F0]">
      <head>
        <script
          dangerouslySetInnerHTML={{
            __html: `window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();window._deferredInstallPrompt=e;});`,
          }}
        />
        {isProd && (
          <script
            dangerouslySetInnerHTML={{
              __html: `
              (function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
              new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
              j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
              'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
              })(window,document,'script','dataLayer','GTM-XXXXXXX');
            `,
            }}
          />
        )}
        {isStaging ||
          (isProd && (
            <script
              dangerouslySetInnerHTML={{
                __html: `(function(){
  function block(e){e.preventDefault();return false;}
  function blockKey(e){
    if(
      (e.key==='F12') ||
      (e.ctrlKey && e.shiftKey && (e.key==='I'||e.key==='i'||e.key==='J'||e.key==='j'||e.key==='C'||e.key==='c')) ||
      (e.ctrlKey && e.key==='U') || (e.ctrlKey && e.key==='u') ||
      (e.ctrlKey && e.key==='S') || (e.ctrlKey && e.key==='s')
    ){
      e.preventDefault();
      e.stopPropagation();
      return false;
    }
    return true;
  }
  document.addEventListener('contextmenu',block);
  document.addEventListener('keydown',blockKey,true);
  document.addEventListener('keyup',function(e){return blockKey(e);},true);
  window.addEventListener('keydown',blockKey,true);
  window.addEventListener('keyup',function(e){return blockKey(e);},true);
})();`,
              }}
            />
          ))}
      </head>
      {/* ${quicksand.variable} ${playfair.variable} ${quicksand.className}*/}
      <body
        className={[
          redHatText.variable,
          lora.variable,
          notoSansSC.variable,
          notoSansKR.variable,
          isChinese ? "font-cn" : isKorean ? "font-kr" : "font-primary",
        ].join(" ")}
      >
        {isProd && (
          <noscript>
            <iframe
              src="https://www.googletagmanager.com/ns.html?id=GTM-PKMX6F6F"
              height="0"
              width="0"
              style={{ display: "none", visibility: "hidden" }}
            />
          </noscript>
        )}
        {/* quicksand.className sets the default body font */}
        {/* The variables make both fonts available throughout the app */}
        {/* <FooterNavbarLayout>
          {children}
        </FooterNavbarLayout> */}
        <Providers>{children}</Providers>
      </body>
    </html>
  );
}

function hslToHex(hsl: string) {
  const [hue, saturation, lightness] = hsl
    .split(/\s+/)
    .map((value, index) =>
      index === 0 ? parseFloat(value) : parseFloat(value) / 100,
    );

  const c = (1 - Math.abs(2 * lightness - 1)) * saturation;
  const x = c * (1 - Math.abs(((hue / 60) % 2) - 1));
  const m = lightness - c / 2;

  let r = 0,
    g = 0,
    b = 0;

  if (hue >= 0 && hue < 60) {
    r = c;
    g = x;
    b = 0;
  } else if (hue >= 60 && hue < 120) {
    r = x;
    g = c;
    b = 0;
  } else if (hue >= 120 && hue < 180) {
    r = 0;
    g = c;
    b = x;
  } else if (hue >= 180 && hue < 240) {
    r = 0;
    g = x;
    b = c;
  } else if (hue >= 240 && hue < 300) {
    r = x;
    g = 0;
    b = c;
  } else if (hue >= 300 && hue < 360) {
    r = c;
    g = 0;
    b = x;
  }

  const toHex = (value: number) =>
    Math.round((value + m) * 255)
      .toString(16)
      .padStart(2, "0");

  return `#${toHex(r)}${toHex(g)}${toHex(b)}`;
}
