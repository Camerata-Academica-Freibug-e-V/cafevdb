#! /bin/bash

set -euo pipefail
trap 'status=$?; echo "Translation update failed (exit status ${status})." >&2' ERR

LANG=${1:-de}

for tool in php realpath rsync xgettext msguniq msgmerge; do
    if ! command -v "$tool" > /dev/null; then
        echo "Missing required command: ${tool}" >&2
        exit 1
    fi
done

APPDIR=$(realpath "$(dirname "$0")/..")
APP=$(basename "$APPDIR")

CLOUDDIR=$(realpath "${APPDIR}/../..")
CLOUDTOOL=${CLOUDTOOL:-${CLOUDDIR}/tools/translationtool/translations/translationtool/translationtool.phar}

for file in \
    "$CLOUDTOOL" \
    "$CLOUDDIR/lib/versioncheck.php" \
    "$CLOUDDIR/lib/base.php" \
    "$APPDIR/dev-scripts/lib/scripts/console-setup.php" \
    "$APPDIR/vendor/autoload.php" \
    "$APPDIR/vendor-wrapped/autoload.php"; do
    if [[ ! -r "$file" ]]; then
        echo "Missing or unreadable translation dependency: ${file}" >&2
        exit 1
    fi
done
for extension in SimpleXML posix; do
    if ! php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$extension"; then
        echo "Missing required PHP extension: ${extension}" >&2
        exit 1
    fi
done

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
echo "Preparing translation sources..."
mkdir -p "$STAGEDIR"
EXCLUDES=(--exclude='/.git' --exclude='/node_modules' --include='/l10n/***' --exclude='l10n')
while IFS= read -r ignored || [[ -n "$ignored" ]]; do
    [[ -z "$ignored" || "$ignored" == \#* ]] && continue
    EXCLUDES+=(--exclude="/${ignored%/}")
done < "$APPDIR/.l10nignore"
rsync -a "${EXCLUDES[@]}" "$APPDIR/" "$STAGEDIR/"

cd "$STAGEDIR"
echo "Extracting translation template..."
php "$CLOUDTOOL" create-pot-files

cp "${STAGEDIR}/translationfiles/templates/${APP}.pot" "${TMPFILE}"
for f in "${APPDIR}"/translationfiles/additions/*.pot ; do
    cat "$f" >> "${TMPFILE}"
done

echo "Extracting PHP constants and enum values..."
bash "$APPDIR"/translationfiles/generate-pot-files-for-php-constants.sh >> "${TMPFILE}"
if php "$APPDIR"/dev-scripts/extract-translatable-enum-values.php > "$WORKDIR/enums.pot"; then
    cat "$WORKDIR/enums.pot" >> "${TMPFILE}"
else
    status=$?
    cat "$WORKDIR/enums.pot" >&2
    echo "Failed to extract translatable enum values." >&2
    exit "$status"
fi
msguniq "${TMPFILE}" | grep -vF '#-#-#-#-#' > "${STAGEDIR}/translationfiles/templates/${APP}.pot"

sed -i -e "s|${STAGEDIR}/||g" -e "s|${APPDIR}/||g" "${STAGEDIR}/translationfiles/templates/${APP}.pot"

STAGED_TRANSLATION=$(realpath "${STAGEDIR}/translationfiles/${LANG}/${APP}.po")
echo "Merging and converting translations for ${LANG}..."
msgmerge -vU --previous --backup=numbered "${STAGED_TRANSLATION}" \
    "${STAGEDIR}/translationfiles/templates/${APP}.pot"
php "$CLOUDTOOL" convert-po-files

cp "${STAGEDIR}/translationfiles/templates/${APP}.pot" "${TEMPLATE}"
cp --backup=numbered "${STAGED_TRANSLATION}" "${TRANSLATION}"
rsync -ac "${STAGEDIR}/l10n/" "${APPDIR}/l10n/"
echo "Translation update complete."
