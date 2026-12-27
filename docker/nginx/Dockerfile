FROM nginx:1.28-alpine

COPY backend/public/ /var/www/html/public/
COPY docker/nginx/backend.conf /etc/nginx/conf.d/default.conf

EXPOSE 80
