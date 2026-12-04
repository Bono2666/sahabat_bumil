package id.co.sahabataqiqah.sahabat_bumil_v2

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // Replaces the unmaintained move_to_background plugin.
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "sahabat_bumil/app")
            .setMethodCallHandler { call, result ->
                if (call.method == "moveTaskToBack") {
                    result.success(moveTaskToBack(true))
                } else {
                    result.notImplemented()
                }
            }
    }
}
