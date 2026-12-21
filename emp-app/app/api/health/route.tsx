// File: app/api/health/route.ts

import { NextResponse } from 'next/server';

export async function GET() {
  try {
    // Perform additional health check logic here, if needed
    return NextResponse.json({ status: 'Ingress is healthy' }, { status: 200 });
  } catch (error) {
    return NextResponse.json({ status: 'Ingress check failed', error: (error as Error).message }, { status: 500 });
  }
}
