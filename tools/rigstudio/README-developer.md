# Rig Studio — notes for the Android developer

Rig Studio is **one file: `index.html`** (about 0.9 MB, everything inside: three.js 3D engine, the app, its styles).
It needs **no internet**, except for the "⬆ Send to panel" button. Please wrap it in a WebView app (APK).

You can try the same file in Chrome first: https://ffteditt.store/rigstudio/

## 1. Put the file in the app

`app/src/main/assets/rigstudio/index.html`

Load it through **WebViewAssetLoader** (gives the page a normal https address, so saving data and sending to the panel work everywhere):

```kotlin
// build.gradle: implementation "androidx.webkit:webkit:1.11.0"
val loader = WebViewAssetLoader.Builder()
    .addPathHandler("/assets/", WebViewAssetLoader.AssetsPathHandler(this))
    .build()

webView.webViewClient = object : WebViewClientCompat() {
    override fun shouldInterceptRequest(view: WebView, request: WebResourceRequest) =
        loader.shouldInterceptRequest(request.url)
}
webView.loadUrl("https://appassets.androidplatform.net/assets/rigstudio/index.html")
```

## 2. WebView settings (all are needed)

```kotlin
with(webView.settings) {
    javaScriptEnabled = true
    domStorageEnabled = true      // the character list is kept in IndexedDB / localStorage
    databaseEnabled = true
    allowFileAccess = true
    mediaPlaybackRequiresUserGesture = false
}
webView.setLayerType(View.LAYER_TYPE_HARDWARE, null)   // 3D (WebGL) needs the GPU
```

`AndroidManifest.xml`: `<uses-permission android:name="android.permission.INTERNET"/>` and `android:hardwareAccelerated="true"`.

## 3. Picking files (Import a character / + Mixamo move)

The page uses normal `<input type="file">`. A WebView only opens the phone's file picker if you handle it:

```kotlin
private var fileCb: ValueCallback<Array<Uri>>? = null
private val pick = registerForActivityResult(ActivityResultContracts.GetContent()) { uri ->
    fileCb?.onReceiveValue(if (uri != null) arrayOf(uri) else null); fileCb = null
}
webView.webChromeClient = object : WebChromeClient() {
    override fun onShowFileChooser(v: WebView, cb: ValueCallback<Array<Uri>>, p: FileChooserParams): Boolean {
        fileCb?.onReceiveValue(null); fileCb = cb
        pick.launch("*/*")          // .glb / .fbx / .obj have no reliable MIME type on Android — allow all
        return true
    }
}
```

## 4. Saving the finished .glb ("💾 Save .glb")

The page calls `AndroidBridge.saveFile(name, base64)` when it exists. Please add it (saves into Downloads):

```kotlin
class Bridge(private val ctx: Context) {
    @JavascriptInterface
    fun saveFile(name: String, base64: String) {
        val bytes = Base64.decode(base64, Base64.DEFAULT)
        val values = ContentValues().apply {
            put(MediaStore.Downloads.DISPLAY_NAME, name)
            put(MediaStore.Downloads.MIME_TYPE, "model/gltf-binary")
        }
        val uri = ctx.contentResolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values) ?: return
        ctx.contentResolver.openOutputStream(uri)?.use { it.write(bytes) }
    }
}
webView.addJavascriptInterface(Bridge(this), "AndroidBridge")
```
(MediaStore.Downloads needs Android 10+. For older phones write to `getExternalFilesDir(DIRECTORY_DOWNLOADS)`.)

## 5. Nothing else

- No login screen is needed. "⬆ Send to panel" uses the address + key typed in the app's ⚙️ Settings.
- Back button: if you like, call `webView.evaluateJavascript("document.getElementById('back')?.click()", null)`.
- A new version of Rig Studio = just replace `index.html`.

## What the app makes

A `.glb` with: the character's mesh, 21 bones with Mixamo names (Hips, Spine, Spine1, Neck, Head, Left/Right Shoulder, Arm, ForeArm, Hand,
UpLeg, Leg, Foot, ToeBase), skin weights (Roblox style = every part follows one bone; Smooth = soft bends), 5 test moves + the Mixamo moves the user added,
and in the root node's `extras.rigStudio`: the face box, skin colour and joint positions. The FFTEdit Store games read all of this.
