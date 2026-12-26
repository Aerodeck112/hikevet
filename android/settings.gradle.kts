pluginManagement {
    repositories {
        google()
        // Oglinda Google a Maven Central (aceleasi artefacte), folosita prima: Central limiteaza des cererile.
        maven("https://maven-central.storage-download.googleapis.com/maven2/")
        mavenCentral()
        gradlePluginPortal()
    }
}
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories {
        google()
        maven("https://maven-central.storage-download.googleapis.com/maven2/")
        mavenCentral()
    }
}
rootProject.name = "HiKeVetFlux"
include(":app")
