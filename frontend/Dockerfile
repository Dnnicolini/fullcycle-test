FROM node:24-bookworm-slim

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .

ENV NEXT_TELEMETRY_DISABLED=1
ARG API_INTERNAL_URL=http://api
ENV API_INTERNAL_URL=$API_INTERNAL_URL
RUN npm run build && chown -R node:node .next

ENV NODE_ENV=production
USER node

CMD ["npm", "run", "start", "--", "--hostname", "0.0.0.0"]
