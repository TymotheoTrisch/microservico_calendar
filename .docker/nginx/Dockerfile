FROM php:8.4-cli-alpine AS public_openapi

WORKDIR /work

COPY docs/api/openapi.yaml ./openapi.yaml
COPY .docker/nginx/filter-public-openapi.php ./filter-public-openapi.php

RUN php filter-public-openapi.php openapi.yaml openapi.public.yaml

FROM nginx:1.27-alpine AS production

WORKDIR /var/www/html

RUN mkdir -p /etc/nginx/includes ./public/swagger

COPY public ./public
COPY --from=public_openapi /work/openapi.public.yaml ./public/swagger/openapi.yaml
COPY .docker/nginx/swagger/index.html ./public/swagger/index.html
COPY .docker/nginx/default.prod.conf /etc/nginx/conf.d/default.conf
COPY .docker/nginx/app.locations.prod.conf /etc/nginx/includes/app.locations.conf

EXPOSE 80
