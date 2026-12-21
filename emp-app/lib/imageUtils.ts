export const getNoCacheImageUrl = (url: string) => {
  if (url.startsWith("data:")) return url; // Don't modify data URLs
  const timestamp = new Date().getTime();
  const separator = url.includes("?") ? "&" : "?";
  return `${url}${separator}t=${timestamp}`;
};
