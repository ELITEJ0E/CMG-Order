export function verifyPassword(plainPassword: string, hashedPassword: string): boolean {
    // This is a simple check, replace with a proper hash comparison in production
    return plainPassword === hashedPassword;
  }
  const secretKey = "MySecretKey";

  export function encryptParameter(value:string):string{

    let result = '';
    for (let i = 0; i < value.length; i++) {
        result += String.fromCharCode(value.charCodeAt(i) ^ secretKey.charCodeAt(i % secretKey.length));
    }
    return btoa(result); // C

  }

  export function decryptParameter(value:string):string {
    const text = atob(value); // Convert from base64
    let result = '';
    for (let i = 0; i < text.length; i++) {
        result += String.fromCharCode(text.charCodeAt(i) ^ secretKey.charCodeAt(i % secretKey.length));
    }
    return result;
}
export function generateSSO(value:string):string {
  const now = new Date();
  const formattedDateTime = now.toISOString();
  const text  = formattedDateTime + "|"+ value;

  const SSO = encryptParameter(text);

  return SSO;
}