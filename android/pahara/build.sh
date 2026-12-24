#!/usr/bin/env bash
# 🛡️ FFT Pahara — builds the APK without Android Studio or Gradle.
# Needs: a JDK (17+) and the Android SDK with "platforms;android-34" and "build-tools" (ANDROID_HOME set).
# The signing key is made once (~/.pahara-release.jks). Keep it: an update installs over the old app only
# when it is signed with the same key. Never share it.
set -euo pipefail
cd "$(dirname "$0")"
PKG=store.ffteditt.pahara; VCODE=1; VNAME=1.0
SDK=${ANDROID_HOME:-${ANDROID_SDK_ROOT:-}}
[ -n "$SDK" ] || { echo "ANDROID_HOME is not set"; exit 1; }
BT=$(ls -d "$SDK"/build-tools/* | sort -V | tail -1)
PLAT="$SDK/platforms/android-34"; [ -d "$PLAT" ] || PLAT=$(ls -d "$SDK"/platforms/android-* | sort -V | tail -1)
JAR="$PLAT/android.jar"
echo "build-tools: $BT"; echo "platform: $PLAT"
OUT=build; rm -rf "$OUT"; mkdir -p "$OUT/gen" "$OUT/classes" "$OUT/dex"

# 1) resources (XML layouts, texts, icons) + manifest
sed "s#<manifest xmlns:android=\"http://schemas.android.com/apk/res/android\">#<manifest xmlns:android=\"http://schemas.android.com/apk/res/android\" package=\"$PKG\">#" src/main/AndroidManifest.xml > "$OUT/AndroidManifest.xml"
"$BT/aapt2" compile --dir src/main/res -o "$OUT/res.zip"
"$BT/aapt2" link -o "$OUT/unsigned.apk" -I "$JAR" --manifest "$OUT/AndroidManifest.xml" --java "$OUT/gen" \
  --min-sdk-version 24 --target-sdk-version 34 --version-code $VCODE --version-name $VNAME "$OUT/res.zip"

# 2) Java code → classes.dex
javac -nowarn -source 8 -target 8 -encoding UTF-8 -bootclasspath "$JAR" -d "$OUT/classes" $(find src/main/java "$OUT/gen" -name '*.java') 2>&1 | grep -v "^warning: \[options\]" || true
[ -f "$OUT/classes/store/ffteditt/pahara/MainActivity.class" ] || { echo "❌ Java compile failed"; exit 1; }
"$BT/d8" --release --min-api 24 --lib "$JAR" --output "$OUT/dex" $(find "$OUT/classes" -name '*.class')
(cd "$OUT/dex" && zip -q ../unsigned.apk classes.dex)

# 3) align + sign
"$BT/zipalign" -f -p 4 "$OUT/unsigned.apk" "$OUT/aligned.apk"
KS=${PAHARA_KEYSTORE:-$HOME/.pahara-release.jks}; PASS=${PAHARA_KS_PASS:-pahara-$(whoami)}
if [ ! -f "$KS" ]; then
  keytool -genkeypair -keystore "$KS" -storepass "$PASS" -keypass "$PASS" -alias pahara -keyalg RSA -keysize 2048 \
    -validity 10000 -dname "CN=FFT Pahara" >/dev/null 2>&1
  chmod 600 "$KS"; echo "🔑 new signing key: $KS (keep it safe, never share it)"
fi
"$BT/apksigner" sign --ks "$KS" --ks-pass "pass:$PASS" --ks-key-alias pahara --out FFT-Pahara.apk "$OUT/aligned.apk"
"$BT/apksigner" verify FFT-Pahara.apk
echo "✅ FFT-Pahara.apk ready ($(du -k FFT-Pahara.apk | cut -f1) KB)"
