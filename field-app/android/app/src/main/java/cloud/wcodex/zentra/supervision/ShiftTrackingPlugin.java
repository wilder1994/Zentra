package cloud.wcodex.zentra.supervision;

import android.Manifest;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.PowerManager;
import android.provider.Settings;
import androidx.core.content.ContextCompat;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;
import java.util.ArrayList;

@CapacitorPlugin(
    name = "ShiftTracking",
    permissions = {
        @Permission(
            alias = "location",
            strings = {
                Manifest.permission.ACCESS_FINE_LOCATION,
                Manifest.permission.ACCESS_COARSE_LOCATION
            }
        ),
        @Permission(
            alias = "background",
            strings = { Manifest.permission.ACCESS_BACKGROUND_LOCATION }
        ),
        @Permission(
            alias = "notifications",
            strings = { Manifest.permission.POST_NOTIFICATIONS }
        )
    }
)
public class ShiftTrackingPlugin extends Plugin {
    private boolean askedLocation = false;
    private boolean askedBackground = false;
    private boolean askedNotifications = false;

    @PluginMethod
    public void ensureReady(PluginCall call) {
        askedLocation = false;
        askedBackground = false;
        askedNotifications = false;
        advanceReady(call);
    }

    @PermissionCallback
    private void onReadyPerm(PluginCall call) {
        advanceReady(call);
    }

    @PluginMethod
    public void rearm(PluginCall call) {
        Intent intent = new Intent(getContext(), ShiftTrackingService.class);
        intent.setAction("rearm");
        try {
            ContextCompat.startForegroundService(getContext(), intent);
        } catch (Exception ignored) {
        }
        call.resolve();
    }

    @PluginMethod
    public void start(PluginCall call) {
        String apiBase = call.getString("apiBase");
        String token = call.getString("token");
        if (apiBase == null || apiBase.isEmpty() || token == null || token.isEmpty()) {
            call.reject("Faltan apiBase o token");
            return;
        }

        String userId = call.getString("userId", "");
        ShiftTrackingStore.save(getContext(), apiBase.replaceAll("/+$", ""), token, userId == null ? "" : userId);

        ArrayList<String> aliases = new ArrayList<>();
        if (!hasLocation()) {
            aliases.add("location");
        }
        if (needsBackground()) {
            aliases.add("background");
        }
        if (needsNotifications()) {
            aliases.add("notifications");
        }
        if (!aliases.isEmpty()) {
            requestPermissionForAliases(aliases.toArray(new String[0]), call, "onTrackingPerms");
            return;
        }

        launchService(call);
    }

    @PermissionCallback
    private void onTrackingPerms(PluginCall call) {
        launchService(call);
    }

    @PluginMethod
    public void stop(PluginCall call) {
        getContext().stopService(new Intent(getContext(), ShiftTrackingService.class));
        ShiftTrackingStore.clear(getContext());
        call.resolve();
    }

    @PluginMethod
    public void status(PluginCall call) {
        JSObject ret = new JSObject();
        ret.put("running", ShiftTrackingService.isRunning());
        ret.put("lastFixAt", ShiftTrackingService.lastFixAt());
        ret.put("unauthorized", ShiftTrackingService.unauthorized());
        ret.put("unauthorizedReason", ShiftTrackingService.unauthorizedReason());
        ret.put("unauthorizedMessage", ShiftTrackingService.unauthorizedMessage());
        call.resolve(ret);
    }

    @PluginMethod
    public void ensureBattery(PluginCall call) {
        boolean ignoring = batteryIgnoring();
        if (!ignoring) {
            openBatterySettings();
        }
        JSObject ret = new JSObject();
        ret.put("ignoring", ignoring);
        call.resolve(ret);
    }

    @PluginMethod
    public void updateToken(PluginCall call) {
        String token = call.getString("token");
        if (token != null && !token.isEmpty()) {
            ShiftTrackingStore.saveToken(getContext(), token);
        }
        call.resolve();
    }

    private void launchService(PluginCall call) {
        if (!hasLocation()) {
            call.reject("Se necesita ubicación precisa para el GPS del turno.");
            return;
        }
        if (needsBackground()) {
            call.reject("Se necesita ubicación todo el tiempo para el GPS con la pantalla apagada.");
            return;
        }
        if (needsNotifications()) {
            call.reject("Se necesita el permiso de notificaciones para el turno.");
            return;
        }
        if (!batteryIgnoring()) {
            call.reject("Deje Zentra fuera del ahorro de batería para que el GPS no se duerma.");
            return;
        }

        try {
            ContextCompat.startForegroundService(
                getContext(),
                new Intent(getContext(), ShiftTrackingService.class)
            );
            JSObject ret = new JSObject();
            ret.put("ok", true);
            call.resolve(ret);
        } catch (Exception e) {
            call.reject(e.getMessage() != null ? e.getMessage() : "No se pudo iniciar el GPS de turno.");
        }
    }

    private boolean hasLocation() {
        return ContextCompat.checkSelfPermission(getContext(), Manifest.permission.ACCESS_FINE_LOCATION)
                == PackageManager.PERMISSION_GRANTED
            || ContextCompat.checkSelfPermission(getContext(), Manifest.permission.ACCESS_COARSE_LOCATION)
                == PackageManager.PERMISSION_GRANTED;
    }

    private void advanceReady(PluginCall call) {
        if (!hasLocation()) {
            if (askedLocation) {
                resolveReady(call);
                return;
            }
            askedLocation = true;
            requestPermissionForAlias("location", call, "onReadyPerm");
            return;
        }
        if (needsBackground()) {
            if (askedBackground) {
                resolveReady(call);
                return;
            }
            askedBackground = true;
            requestPermissionForAlias("background", call, "onReadyPerm");
            return;
        }
        if (needsNotifications()) {
            if (askedNotifications) {
                resolveReady(call);
                return;
            }
            askedNotifications = true;
            requestPermissionForAlias("notifications", call, "onReadyPerm");
            return;
        }
        if (!batteryIgnoring()) {
            openBatterySettings();
        }
        resolveReady(call);
    }

    private void resolveReady(PluginCall call) {
        JSObject ret = new JSObject();
        ret.put("location", hasLocation());
        ret.put("background", Build.VERSION.SDK_INT < 29 || hasBackground());
        ret.put("notifications", !needsNotifications());
        ret.put("battery", batteryIgnoring());
        call.resolve(ret);
    }

    private boolean hasBackground() {
        return ContextCompat.checkSelfPermission(getContext(), Manifest.permission.ACCESS_BACKGROUND_LOCATION)
            == PackageManager.PERMISSION_GRANTED;
    }

    private boolean needsBackground() {
        return Build.VERSION.SDK_INT >= 29 && !hasBackground();
    }

    private boolean batteryIgnoring() {
        PowerManager power = (PowerManager) getContext().getSystemService(android.content.Context.POWER_SERVICE);
        return power != null && power.isIgnoringBatteryOptimizations(getContext().getPackageName());
    }

    private void openBatterySettings() {
        if (batteryIgnoring()) {
            return;
        }
        try {
            Intent intent = new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS);
            intent.setData(Uri.parse("package:" + getContext().getPackageName()));
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            getContext().startActivity(intent);
        } catch (Exception ignored) {
        }
    }

    private boolean needsNotifications() {
        return Build.VERSION.SDK_INT >= 33
            && getPermissionState("notifications") != PermissionState.GRANTED
            && ContextCompat.checkSelfPermission(getContext(), Manifest.permission.POST_NOTIFICATIONS)
                != PackageManager.PERMISSION_GRANTED;
    }
}
