#!/usr/bin/env bash
##
# Lets Drupal enable the dependencies that Composer installs leniently.
#
# The lenient plugin installs the packages in extra.drupal-lenient.allowed-list
# of composer.dev.json, although they do not declare Drupal 12 support yet.
# Their info files still reject the core, so Drupal will not enable them. This
# adds the core major to those info files only, the way Drupal.org CI does for
# its next major jobs. CONTRIBUTING.md says when to remove it.
#
set -eu

major=$(sed -n "s/.*const VERSION = '\([0-9]*\)\..*/\1/p" build/web/core/lib/Drupal.php)
packages=$(php -r '$json = json_decode(file_get_contents("composer.dev.json"), TRUE); echo implode(" ", $json["extra"]["drupal-lenient"]["allowed-list"] ?? []);')

for package in $packages; do
  path=$(composer --working-dir=build show --path --no-interaction "$package" 2>/dev/null | awk '{print $2}') || continue
  [ -n "$path" ] || continue

  find "$path" -name '*.info.yml' -not -path '*/tests/*' | while read -r file; do
    if grep -q '^core_version_requirement:' "$file" && ! grep -q "^core_version_requirement:.*\^${major}\b" "$file"; then
      # Keeps any quotes around the constraint.
      # An attached backup suffix works with both GNU and BSD sed.
      sed -E -i.bak "s/^(core_version_requirement: *)(['\"]?)(.*[^'\"])(['\"]?) *$/\1\2\3 || ^${major}\4/" "$file"
      rm -f "$file.bak"
      echo "  Allowed Drupal ${major} in ${file#"$PWD/"}."
    fi
  done
done
