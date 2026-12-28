FROM node:22-alpine AS admin-build
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build:admin

FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip ffmpeg libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install intl mysqli pdo_mysql zip gd exif \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN printf 'upload_max_filesize=25M\npost_max_size=28M\n' > /usr/local/etc/php/conf.d/eduverse-uploads.ini
RUN apt-get update && apt-get install -y --no-install-recommends python3-venv \
    && python3 -m venv /opt/eduverse-pdf \
    && /opt/eduverse-pdf/bin/pip install --no-cache-dir pyHanko==0.38.2 pypdfium2==5.15.2 reportlab==5.1.2 \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
RUN composer create-project codeigniter4/appstarter . --no-interaction --prefer-dist --no-install
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts
RUN touch .env
COPY ./app ./app
COPY docs/ ./docs/
COPY index.html login.html portal.html apply.html public-enquiry.html ./app/Views/pages/
COPY public-enquiry.css landing.css landing.js fonts.css ./public/
COPY workspace.js ./public/
COPY home.js ./public/
COPY agenda.js ./public/
COPY operations.js ./public/
COPY assets/fonts/ ./public/fonts/
COPY assets/landing/ ./public/previews/
COPY assets/product-tour/ ./public/product-media/
COPY auth.css auth.js styles.css app.js portal.css portal.js school.js school.css form-errors.js form-errors.css admissions.js admissions.css apply.js ./public/
COPY learning.js learning-delivery.js digital-board.js learning.css ./public/
COPY quizzes.js ./public/
COPY school-exams.js ./public/
COPY report-cards.js report-cards.css ./public/
COPY fees.js ./public/
COPY family.js ./public/
COPY teaching.js ./public/
COPY assessment-worker.sh reminder-worker.sh ./
COPY scripts/sign-report-pdf.py ./scripts/sign-report-pdf.py
COPY scripts/sanitize-form-pdf.py ./scripts/sanitize-form-pdf.py
COPY scripts/render-board-pdf.py ./scripts/render-board-pdf.py
COPY mobile-demo.html ./public/mobile-demo.html
COPY router.php ./public/router.php
COPY --from=admin-build /build/assets/admin ./public/admin
COPY --from=admin-build /build/assets/admin/portal.html ./app/Views/pages/portal.html
COPY admin-shell.css ./public/admin-shell.css
COPY shared-hosting.js ./public/shared-hosting.js
RUN rm -f ./public/robots.txt
EXPOSE 8080
# The base image's entrypoint is a /bin/sh script, and sh drops variables with dots in their names
# (database.default.hostname, app.baseURL) before PHP can read them. Start PHP directly.
ENTRYPOINT []
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public", "public/router.php"]

