package ro.hikevet.flux

import android.app.Activity
import android.app.admin.DevicePolicyManager
import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.os.PersistableBundle

/** Android 12+: la configurarea prin QR, aplicatia cere modul „telefon administrat complet” (kiosk). */
class ProvisioningModeActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Prefs(this).saveExtras(extrasOf(intent))
        setResult(RESULT_OK, Intent().putExtra(DevicePolicyManager.EXTRA_PROVISIONING_MODE, DevicePolicyManager.PROVISIONING_MODE_FULLY_MANAGED_DEVICE))
        finish()
    }
}

/** Conformitate: aplicam regulile de kiosk si confirmam; extrasul din QR vine si aici. */
class PolicyComplianceActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Prefs(this).saveExtras(extrasOf(intent))
        Kiosk.applyPolicies(this)
        setResult(RESULT_OK)
        finish()
    }
}

internal fun extrasOf(intent: Intent): PersistableBundle? =
    if (Build.VERSION.SDK_INT >= 33) {
        intent.getParcelableExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE, PersistableBundle::class.java)
    } else {
        @Suppress("DEPRECATION") intent.getParcelableExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE)
    }
