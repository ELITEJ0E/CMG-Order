import java.io.File
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Release signing (docs/plans/pos/plan.md, D3). A staging or prod release is signed with its flavour's own key, which
// lives outside the repo so that every checkout and worktree signs with the same one: key.properties and the keystores
// in $GENIE_POS_SIGNING_DIR, by default ~/.config/genie/pos-terminal-signing (made by tool/create-signing-keys).
// Android refuses an update signed with another key, so a tablet would have to uninstall, losing its unsent sales.
val signedFlavours = listOf("staging", "prod")
val signingDir = File(
    System.getenv("GENIE_POS_SIGNING_DIR")
        ?: "${System.getProperty("user.home")}/.config/genie/pos-terminal-signing",
)
val signingProperties = Properties().apply {
    val file = File(signingDir, "key.properties")
    if (file.isFile) file.inputStream().use { load(it) }
}
fun hasSigningKey(flavour: String) = signingProperties.getProperty("$flavour.storeFile") != null

android {
    namespace = "app.genie.pos.terminal"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // A placeholder, to confirm before the first release: it can't change once tablets are enrolled
        // (docs/plans/pos/notes-T1.md, "Decisions").
        applicationId = "app.genie.pos.terminal"
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        signedFlavours.filter(::hasSigningKey).forEach { flavour ->
            create(flavour) {
                storeFile = File(signingDir, signingProperties.getProperty("$flavour.storeFile"))
                storePassword = signingProperties.getProperty("$flavour.storePassword")
                keyAlias = signingProperties.getProperty("$flavour.keyAlias")
                keyPassword = signingProperties.getProperty("$flavour.keyPassword")
            }
        }
    }

    // Each flavour has its own application ID, so dev, staging and prod install side by side, and its own name on
    // the launcher (app_name in src/main/res, overridden in src/dev and src/staging). The backend's base URL comes
    // from config/<flavour>.json (--dart-define-from-file), not from here.
    //
    // A flavour's signing config applies to its release builds only: the debug build type keeps the debug key, which
    // takes precedence, so `flutter run` works for every flavour without the keys.
    flavorDimensions += "environment"
    productFlavors {
        create("dev") {
            dimension = "environment"
            applicationIdSuffix = ".dev"
            versionNameSuffix = "-dev"
            signingConfig = signingConfigs.getByName("debug")
        }
        create("staging") {
            dimension = "environment"
            applicationIdSuffix = ".staging"
            versionNameSuffix = "-staging"
            signingConfigs.findByName("staging")?.let { signingConfig = it }
        }
        create("prod") {
            dimension = "environment"
            signingConfigs.findByName("prod")?.let { signingConfig = it }
        }
    }
}

// A staging or prod release without its key stops here, before an unsigned build, or one signed with the debug key,
// can reach a tablet that would then refuse every properly signed update.
signedFlavours.filterNot(::hasSigningKey).forEach { flavour ->
    val message = "No $flavour signing key in $signingDir/key.properties. Run tool/create-signing-keys once, or " +
        "restore the keys from their backup (README, \"Release signing\")."
    tasks.matching { it.name == "pre${flavour.replaceFirstChar(Char::uppercase)}ReleaseBuild" }.configureEach {
        doFirst { throw GradleException(message) }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}
