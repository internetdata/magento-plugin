# A Magento Open Source of one exact release, from Mage-OS's open mirror of its packages, for scripts/e2e.sh.
ARG DEBIAN=trixie-20261123-slim
FROM debian:${DEBIAN}
ARG MAGENTO
ARG PHP=8.4
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends ca-certificates composer unzip \
    "php${PHP}-bcmath" "php${PHP}-cli" "php${PHP}-curl" "php${PHP}-gd" "php${PHP}-intl" "php${PHP}-mbstring" \
    "php${PHP}-mysql" "php${PHP}-soap" "php${PHP}-xml" "php${PHP}-zip" > /dev/null && \
    echo 'memory_limit = 4G' > "/etc/php/${PHP}/cli/conf.d/99-magento.ini"
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1
RUN composer create-project --no-progress --quiet --repository-url=https://mirror.mage-os.org/ \
    "magento/project-community-edition:${MAGENTO}" /magento
WORKDIR /magento
