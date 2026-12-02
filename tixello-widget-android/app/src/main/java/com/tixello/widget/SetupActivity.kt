package com.tixello.widget

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.view.View
import android.widget.EditText
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.widget.SwitchCompat
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import com.tixello.widget.widget.WidgetRenderer
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/**
 * Setarile: conexiunea, cat de des intreaba, cum alerteaza si ce inseamna
 * fiecare cifra.
 */
class SetupActivity : AppCompatActivity() {

    private lateinit var urlInput: EditText
    private lateinit var tokenInput: EditText
    private lateinit var statusView: TextView
    private var editingConnection = false

    private val intervalViews = mapOf(
        15 to R.id.int_15,
        30 to R.id.int_30,
        60 to R.id.int_60,
        300 to R.id.int_300
    )

    private val notificationPermission = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (!granted) toast(getString(R.string.setup_notifications_denied))
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_setup)

        urlInput = findViewById(R.id.input_url)
        tokenInput = findViewById(R.id.input_token)
        statusView = findViewById(R.id.text_status)

        findViewById<TextView>(R.id.text_version).text = getString(R.string.setup_version, BuildConfig.VERSION_NAME)
        findViewById<View>(R.id.button_back).setOnClickListener { finish() }
        findViewById<View>(R.id.button_change).setOnClickListener {
            editingConnection = true
            renderConnection()
        }
        findViewById<View>(R.id.button_save).setOnClickListener { saveAndTest() }
        findViewById<View>(R.id.button_test_alert).setOnClickListener { testAlert() }
        findViewById<View>(R.id.button_battery).setOnClickListener { openBatterySettings() }
        findViewById<View>(R.id.button_notification_settings).setOnClickListener { openNotificationSettings() }

        intervalViews.forEach { (seconds, id) ->
            findViewById<View>(id).setOnClickListener {
                pollSeconds = seconds
                renderIntervals()
            }
        }

        findViewById<TextView>(R.id.def_scope).text = getText(R.string.def_scope)
        findViewById<TextView>(R.id.def_tickets).text = getText(R.string.def_tickets)
        findViewById<TextView>(R.id.def_revenue).text = getText(R.string.def_revenue)
        findViewById<TextView>(R.id.def_compare).text = getText(R.string.def_compare)

        findViewById<TextView>(R.id.hint_tracking).text = getString(R.string.setup_tracking_hint)
        findViewById<TextView>(R.id.hint_sound).text = getString(R.string.setup_sound_hint)
        findViewById<TextView>(R.id.hint_vibrate).visibility = View.GONE
        findViewById<TextView>(R.id.hint_threshold).text = getString(R.string.setup_threshold_hint)
        findViewById<TextView>(R.id.hint_quiet).text = getString(R.string.setup_quiet_hint)

        Notifier.ensureChannels(this)
        requestNotificationPermissionIfNeeded()
    }

    override fun onResume() {
        super.onResume()

        urlInput.setText(baseUrl.ifEmpty { DEFAULT_URL })
        tokenInput.setText(token)

        renderConnection()
        renderIntervals()
        bindSwitches()
    }

    private fun renderConnection() {
        val configured = isConfigured()
        val showForm = !configured || editingConnection

        findViewById<View>(R.id.connection_summary).visibility = if (showForm) View.GONE else View.VISIBLE
        findViewById<View>(R.id.connection_form).visibility = if (showForm) View.VISIBLE else View.GONE

        findViewById<TextView>(R.id.text_host).text = Uri.parse(baseUrl).host ?: baseUrl
        findViewById<TextView>(R.id.text_token_status).text =
            tokenName?.takeIf { it.isNotBlank() }?.let { getString(R.string.setup_token_ok, it) }
                ?: getString(R.string.setup_token_ok_plain)
    }

    private fun renderIntervals() {
        /* Un interval vechi (2 sau 15 minute) se arata pe cel mai apropiat. */
        val current = intervalViews.keys.minByOrNull { kotlin.math.abs(it - pollSeconds) }

        intervalViews.forEach { (seconds, id) ->
            val view = findViewById<TextView>(id)
            val selected = seconds == current
            view.setBackgroundResource(if (selected) R.drawable.bg_seg_selected_small else 0)
            view.setTextColor(
                ContextCompat.getColor(this, if (selected) R.color.widget_text else R.color.widget_muted)
            )
        }
    }

    private fun bindSwitches() {
        fun bind(id: Int, value: Boolean, onChange: (Boolean) -> Unit) {
            val switch = findViewById<SwitchCompat>(id)
            switch.setOnCheckedChangeListener(null)
            switch.isChecked = value
            switch.setOnCheckedChangeListener { _, checked -> onChange(checked) }
        }

        bind(R.id.switch_tracking, serviceEnabled) { on ->
            if (on) startTracking() else stopTracking()
        }
        bind(R.id.switch_sound, alertSound) { alertSound = it }
        bind(R.id.switch_vibrate, alertVibrate) { alertVibrate = it }
        bind(R.id.switch_threshold, alertOnlyAbove) { alertOnlyAbove = it }
        bind(R.id.switch_quiet, quietHours) { quietHours = it }
    }

    private fun saveAndTest() {
        val url = urlInput.text.toString().trim().trimEnd('/')
        val tokenValue = tokenInput.text.toString().trim()

        if (url.isEmpty() || tokenValue.isEmpty()) {
            showStatus(getString(R.string.setup_missing_fields))
            return
        }

        if (!url.startsWith("https://") && !url.startsWith("http://")) {
            showStatus(getString(R.string.setup_url_scheme))
            return
        }

        showStatus(getString(R.string.setup_checking))

        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { TixelloApi.ping(url, tokenValue) }

            when (result) {
                is TixelloApi.Result.Ok -> {
                    /* Salvam doar ce a trecut verificarea. */
                    val changedToken = token != tokenValue
                    baseUrl = url
                    token = tokenValue
                    tokenName = result.value
                    if (changedToken) lastCommissionId = -1L
                    alertsEnabled = true
                    editingConnection = false
                    renderConnection()
                    showStatus(getString(R.string.setup_syncing))

                    val outcome = withContext(Dispatchers.IO) {
                        SyncEngine.sync(this@SetupActivity, allowAlerts = false)
                    }
                    showStatus(
                        when (outcome) {
                            is SyncEngine.Outcome.Ok -> getString(R.string.setup_sync_ok, Format.relativeTime(syncedAt))
                            is SyncEngine.Outcome.Failed -> getString(R.string.setup_check_failed, outcome.message)
                            is SyncEngine.Outcome.NotConfigured -> getString(R.string.setup_missing_fields)
                        }
                    )

                    /* Prima configurare porneste si urmarirea. */
                    if (!serviceEnabled) {
                        startTracking()
                        bindSwitches()
                    }
                    WidgetRenderer.refreshAll(this@SetupActivity)
                }
                is TixelloApi.Result.Err -> showStatus(getString(R.string.setup_check_failed, result.message))
            }
        }
    }

    private fun startTracking() {
        if (!isConfigured()) {
            toast(getString(R.string.setup_missing_fields))
            bindSwitches()
            return
        }

        requestNotificationPermissionIfNeeded()
        PollScheduler.start(this)
        toast(getString(R.string.setup_started))
    }

    private fun stopTracking() {
        PollScheduler.stop(this)
        toast(getString(R.string.setup_stopped))
    }

    /**
     * Alerta de proba: acelasi canal, acelasi sunet si aceeasi vibratie ca la
     * un comision real.
     */
    private fun testAlert() {
        requestNotificationPermissionIfNeeded()
        Notifier.notifyTest(this)
        showStatus(getString(R.string.setup_test_alert_sent))
    }

    private fun showStatus(text: String) {
        statusView.visibility = View.VISIBLE
        statusView.text = text
    }

    private fun requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU) return

        val granted = ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) ==
            PackageManager.PERMISSION_GRANTED

        if (!granted) notificationPermission.launch(Manifest.permission.POST_NOTIFICATIONS)
    }

    /**
     * Ecranul de optimizare a bateriei. Deschidem lista de setari, nu cerem
     * exceptarea direct: permisiunea pentru dialogul direct e restrictionata.
     */
    private fun openBatterySettings() {
        try {
            startActivity(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))
        } catch (e: Exception) {
            startActivity(
                Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS)
                    .setData(Uri.fromParts("package", packageName, null))
            )
        }
    }

    private fun openNotificationSettings() {
        val intent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS)
                .putExtra(Settings.EXTRA_APP_PACKAGE, packageName)
        } else {
            Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS)
                .setData(Uri.fromParts("package", packageName, null))
        }

        startActivity(intent)
    }

    private fun toast(message: String) {
        Toast.makeText(this, message, Toast.LENGTH_SHORT).show()
    }

    companion object {
        private const val DEFAULT_URL = "https://core.tixello.com"
    }
}
