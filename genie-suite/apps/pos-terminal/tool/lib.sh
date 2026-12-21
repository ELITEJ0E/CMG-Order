# Shared by the scripts in tool/ (sourced, not run): where the app, the signing keys, the JDK and adb are.

APP_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)

# The release keys live outside the repo, so every checkout and worktree signs with the same ones; the Gradle build
# reads the same folder (android/app/build.gradle.kts, "Release signing").
SIGNING_DIR=${GENIE_POS_SIGNING_DIR:-$HOME/.config/genie/pos-terminal-signing}

ANDROID_SDK=${ANDROID_HOME:-${ANDROID_SDK_ROOT:-$HOME/Library/Android/sdk}}
ADB=$ANDROID_SDK/platform-tools/adb

die() { printf 'error: %s\n' "$*" >&2; exit 1; }
note() { printf 'note: %s\n' "$*" >&2; }
step() { printf '\n==> %s\n' "$*"; }

# The JDK for keytool and bundletool: JAVA_HOME if set, else Android Studio's, which is the one Flutter's Gradle build
# uses on this Mac (`fvm flutter doctor -v`, "Java binary at").
java_home() {
    if [[ -n ${JAVA_HOME:-} && -x $JAVA_HOME/bin/java ]]; then
        printf '%s\n' "$JAVA_HOME"
        return
    fi
    local studio="/Applications/Android Studio.app/Contents/jbr/Contents/Home"
    [[ -x $studio/bin/java ]] || die "no JDK found: set JAVA_HOME, or install Android Studio"
    printf '%s\n' "$studio"
}

# One value from the signing folder's key.properties, e.g. `signing_property staging.keyAlias`.
signing_property() {
    local value
    value=$(sed -n "s/^$1=//p" "$SIGNING_DIR/key.properties" | head -n 1)
    [[ -n $value ]] || die "$1 is missing from $SIGNING_DIR/key.properties"
    printf '%s\n' "$value"
}
