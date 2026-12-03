#!/bin/sh
# Rebuild the minified public stylesheet after editing bmlhs/css/school-theme.css.
set -e
npx --yes clean-css-cli -O1 -o bmlhs/css/school-theme.min.css bmlhs/css/school-theme.css
