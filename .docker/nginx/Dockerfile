FROM nginx:1.27-alpine AS production

WORKDIR /var/www/html

RUN mkdir -p /etc/nginx/includes

COPY public ./public
COPY .docker/nginx/default.prod.conf /etc/nginx/conf.d/default.conf
COPY .docker/nginx/app.locations.prod.conf /etc/nginx/includes/app.locations.conf

EXPOSE 80
