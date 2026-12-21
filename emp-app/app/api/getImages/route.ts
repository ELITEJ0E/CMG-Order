import { NextResponse } from 'next/server';
import { Storage } from '@google-cloud/storage';

export async function GET(request: Request) {
  const { searchParams } = new URL(request.url);
  const folder = searchParams.get('folder') || '';

  try {
    const storage = new Storage({
      projectId: process.env.GOOGLE_CLOUD_PROJECT_ID,
      keyFilename: process.env.GOOGLE_CLOUD_KEYFILE,
    });

    const bucketName = process.env.GOOGLE_CLOUD_BUCKET_NAME;
    if (!bucketName) {
      throw new Error('Bucket name is not defined');
    }

    const [files] = await storage.bucket(bucketName).getFiles({
      prefix: folder,
    });

    const imageUrls = files
      .filter(file => file.name !== folder) // Exclude the folder itself
      .map(file => {
        return `https://storage.googleapis.com/${bucketName}/${file.name}`;
      });

    return NextResponse.json(imageUrls);
  } catch (error) {
    console.error('Error fetching images:', error);
    return NextResponse.json({ error: 'Error fetching images' }, { status: 500 });
  }
}
// export async function getimage(request: Request) {
//     const { searchParams } = new URL(request.url);
//     const imagePath = searchParams.get('path');
  
//     if (!imagePath) {
//       return NextResponse.json({ error: 'Image path is required' }, { status: 400 });
//     }
  
//     try {
//       const storage = new Storage({
//         projectId: process.env.GOOGLE_CLOUD_PROJECT_ID,
//         keyFilename: process.env.GOOGLE_CLOUD_KEYFILE,
//       });
  
//       const bucketName = process.env.GOOGLE_CLOUD_BUCKET_NAME;
//       if (!bucketName) {
//         throw new Error('Bucket name is not defined');
//       }
  
//       console.log(`Attempting to access image: ${imagePath} in bucket: ${bucketName}`);
  
//       const bucket = storage.bucket(bucketName);
//       const file = bucket.file(imagePath);
  
//       const [exists] = await file.exists();
//       if (!exists) {
//         console.error('File does not exist');
//         return NextResponse.json({ error: 'File not found' }, { status: 404 });
//       }
  
//       const [signedUrl] = await file.getSignedUrl({
//         action: 'read',
//         expires: Date.now() + 15 * 60 * 1000, // URL expires in 15 minutes
//       });
  
//       return NextResponse.json({ url: signedUrl });
//     } catch (error) {
//       console.error('Error details:', error);
      
//     //   if (error.code === 403) {
//     //     console.error('Permission denied. Check your service account permissions.');
//     //     return NextResponse.json({ error: 'Permission denied', details: error.message }, { status: 403 });
//     //   }
      
//       return NextResponse.json({ error: 'Error fetching image' }, { status: 500 });
//     }
//   }
