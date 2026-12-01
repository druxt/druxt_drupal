#!/usr/bin/env bash
##
# Adds the contrib Contact module to a build whose core has none.
#
# The contact path translator and its kernel test need the contact module.
# Drupal 12 removed it from core, and the contrib release only installs on
# core 11.4 and later, so composer.json cannot require it for every core.
#
set -eu

if [ -d build/web/core/modules/contact ]; then
  echo "  Core provides the contact module."
  exit 0
fi

composer --working-dir=build require --dev --no-interaction --with-all-dependencies drupal/contact
