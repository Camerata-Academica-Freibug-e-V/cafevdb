#! /bin/bash

set -euo pipefail

LANG=${1:-de}

APPDIR=$(realpath "$(dirname "$0")/..")
APP=$(basename "$APPDIR")

CLOUDDIR=$(realpath "${APPDIR}/../..")
CLOUDTOOL=${CLOUDTOOL:-${CLOUDDIR}/tools/translationtool/translations/translationtool/translationtool.phar}

WORKDIR=$(mktemp -d)
STAGEDIR=${WORKDIR}/${APP}
TMPFILE=${WORKDIR}/combined.pot
TEMPLATE=${APPDIR}/translationfiles/templates/${APP}.pot
TRANSLATION=${APPDIR}/translationfiles/${LANG}/${APP}.po
TRANSLATION=$(realpath "$TRANSLATION")

function cleanup() {
    rm -rf -- "${WORKDIR}"
}
trap cleanup EXIT

# The translation tool discovers nested apps before applying .l10nignore.
mkdir -p "$STAGEDIR"
EXCLUDES=(--exclude='/.git' --exclude='/node_modules' --include='/l10n/***' --exclude='l10n')
while IFS= read -r ignored || [[ -n "$ignored" ]]; do
    [[ -z "$ignored" || "$ignored" == \#* ]] && continue
    EXCLUDES+=(--exclude="/${ignored%/}")
done < "$APPDIR/.l10nignore"
rsync -a "${EXCLUDES[@]}" "$APPDIR/" "$STAGEDIR/"

cd "$STAGEDIR"
php "$CLOUDTOOL" create-pot-files

cp "${STAGEDIR}/translationfiles/templates/${APP}.pot" "${TMPFILE}"
for f in "${APPDIR}"/translationfiles/additions/*.pot ; do
    cat "$f" >> "${TMPFILE}"
done

bash "$APPDIR"/translationfiles/generate-pot-files-for-php-constants.sh >> "${TMPFILE}"
php "$APPDIR"/dev-scripts/extract-translatable-enum-values.php >> "${TMPFILE}"
msguniq "${TMPFILE}" | grep -vF '#-#-#-#-#' > "${STAGEDIR}/translationfiles/templates/${APP}.pot"

sed -i -e "s|${STAGEDIR}/||g" -e "s|${APPDIR}/||g" "${STAGEDIR}/translationfiles/templates/${APP}.pot"

STAGED_TRANSLATION=$(realpath "${STAGEDIR}/translationfiles/${LANG}/${APP}.po")
msgmerge -vU --previous --backup=numbered "${STAGED_TRANSLATION}" \
    "${STAGEDIR}/translationfiles/templates/${APP}.pot"
php "$CLOUDTOOL" convert-po-files

cp "${STAGEDIR}/translationfiles/templates/${APP}.pot" "${TEMPLATE}"
cp --backup=numbered "${STAGED_TRANSLATION}" "${TRANSLATION}"
rsync -a "${STAGEDIR}/l10n/" "${APPDIR}/l10n/"
