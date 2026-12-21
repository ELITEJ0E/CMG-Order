FROM node:22-alpine AS base

ENV PNPM_HOME="/pnpm"
ENV PATH="$PNPM_HOME:$PATH"


COPY package.json ./
COPY pnpm-lock.yaml ./

RUN corepack enable
RUN apk add --no-cache jq libc6-compat && \
  PNPM_VERSION=$(cat package.json | jq -r '.packageManager' | sed 's/pnpm@//') && \
  corepack prepare pnpm@${PNPM_VERSION} --activate

# Stage 1: Install dependencies
FROM base AS deps
WORKDIR /app
COPY . ./
COPY package.json ./
COPY pnpm-lock.yaml ./

RUN pnpm install --frozen-lockfile

# Stage 2: Build the application
FROM base AS builder
WORKDIR /app
COPY --from=deps /app/node_modules ./node_modules
COPY . .
RUN pnpm build

# Stage 3: Production server
FROM base AS runner
WORKDIR /app
ENV NODE_ENV=production
COPY --from=builder /app/public ./public
COPY --from=builder /app/.next/standalone ./
COPY --from=builder /app/.next/static ./.next/static

EXPOSE 3000
CMD ["node", "server.js"]
