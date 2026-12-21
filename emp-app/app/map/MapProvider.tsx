"use client";

import { type Libraries, useJsApiLoader } from "@react-google-maps/api";
import { type ReactNode } from "react";

const libraries = ["places", "drawing", "geometry"];


export function MapScriptPreloader() {
  useJsApiLoader({
    googleMapsApiKey: process.env.NEXT_PUBLIC_GOOGLE_MAP_API!,
    libraries: libraries as Libraries,
  });

  return null;
}

export function MapProvider({
  children,
  loadingFallback = <p>Loading ...</p>,
}: {
  children: ReactNode;
  loadingFallback?: ReactNode;
}) {
  const { isLoaded: scriptLoaded, loadError } = useJsApiLoader({
    googleMapsApiKey: process.env.NEXT_PUBLIC_GOOGLE_MAP_API!, // Changed here
    libraries: libraries as Libraries,
  });

  if (loadError) return <p>Encountered error while loading google maps</p>;

  if (!scriptLoaded) return loadingFallback;

  return children;
}
