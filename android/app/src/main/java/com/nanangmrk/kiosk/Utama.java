package com.nanangmrk.kiosk;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Insets;
import android.net.Uri;
import android.net.http.SslError;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.WindowInsets;
import android.view.inputmethod.InputMethodManager;
import android.webkit.*;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;
import java.io.IOException;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import org.json.JSONException;
import org.json.JSONObject;

/** Halaman login, lalu dashboard Kiosk MRK dari server yang dipilih. Yang disimpan di HP hanya token, bukan password. */
public class Utama extends Activity {
    private static final String COOKIE = "kiosk_ingat";
    private static final int PILIH_FILE = 1;

    private SharedPreferences simpanan;
    private WebView web;
    private View login, putus, putar;
    private EditText link, username, password;
    private TextView salah;
    private String server = "";
    private boolean gagalMuat, hapusRiwayat;
    private ValueCallback<Uri[]> penerimaFile;

    @Override
    protected void onCreate(Bundle s) {
        super.onCreate(s);
        setContentView(R.layout.utama);
        simpanan = getSharedPreferences("kiosk", MODE_PRIVATE);
        web = findViewById(R.id.web);
        login = findViewById(R.id.login);
        putus = findViewById(R.id.putus);
        putar = findViewById(R.id.putar);
        link = findViewById(R.id.link);
        username = findViewById(R.id.username);
        password = findViewById(R.id.password);
        salah = findViewById(R.id.salah);
        findViewById(R.id.akar).setOnApplyWindowInsetsListener(this::sesuaikanTepi);
        findViewById(R.id.masuk).setOnClickListener(v -> masuk());
        findViewById(R.id.ulang).setOnClickListener(v -> bukaDashboard());
        findViewById(R.id.ganti).setOnClickListener(v -> tampilkanLogin());
        password.setOnEditorActionListener((v, aksi, ev) -> {
            masuk();
            return true;
        });
        siapkanWeb();

        server = simpanan.getString("server", "");
        link.setText(server);
        username.setText(simpanan.getString("username", ""));
        if (masihMasuk()) bukaDashboard();
        else tampilkanLogin();
    }

    private WindowInsets sesuaikanTepi(View akar, WindowInsets w) {
        if (Build.VERSION.SDK_INT < 30) return akar.onApplyWindowInsets(w);
        Insets t = w.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
        View atas = findViewById(R.id.atas);
        atas.getLayoutParams().height = t.top;
        atas.requestLayout();
        akar.setPadding(t.left, 0, t.right, t.bottom);
        return WindowInsets.CONSUMED;
    }

    private void tampilkan(View v) {
        for (View x : new View[] {web, login, putus, putar}) x.setVisibility(x == v ? View.VISIBLE : x == web ? View.INVISIBLE : View.GONE);
    }

    // --- Login ---

    private boolean masihMasuk() {
        String c = server.isEmpty() ? null : CookieManager.getInstance().getCookie(server);
        return c != null && c.contains(COOKIE + "=");
    }

    private void tampilkanLogin() {
        web.stopLoading();
        web.loadUrl("about:blank");
        password.setText("");
        findViewById(R.id.masuk).setEnabled(true);
        tampilkan(login);
    }

    private void masuk() {
        View tombol = findViewById(R.id.masuk);
        if (!tombol.isEnabled()) return;
        String tujuan, nama = username.getText().toString().trim(), sandi = password.getText().toString();
        try {
            tujuan = Alamat.rapikan(link.getText().toString());
        } catch (IllegalArgumentException e) {
            tulisSalah(e.getMessage());
            return;
        }
        if (nama.isEmpty() || sandi.isEmpty()) {
            tulisSalah("Isi username dan password.");
            return;
        }
        tulisSalah(null);
        getSystemService(InputMethodManager.class).hideSoftInputFromWindow(password.getWindowToken(), 0);
        tombol.setEnabled(false);
        putar.setVisibility(View.VISIBLE);
        String agen = web.getSettings().getUserAgentString();
        new Thread(() -> {
            JSONObject jawaban;
            try {
                jawaban = mintaToken(tujuan, nama, sandi, agen);
            } catch (IOException e) {
                jawaban = pesan("Server tidak bisa dihubungi. Periksa link dan internet HP.");
            }
            JSONObject j = jawaban;
            runOnUiThread(() -> selesaiMasuk(tujuan, nama, j));
        }).start();
    }

    private static JSONObject pesan(String teks) {
        try {
            return new JSONObject().put("pesan", teks);
        } catch (JSONException e) {
            throw new IllegalStateException(e);
        }
    }

    private static JSONObject mintaToken(String tujuan, String nama, String sandi, String agen) throws IOException {
        HttpURLConnection c = (HttpURLConnection) new URL(tujuan + "/api/masuk").openConnection();
        try {
            c.setConnectTimeout(15000);
            c.setReadTimeout(30000);
            c.setInstanceFollowRedirects(false); // password tidak ikut dikirim ke alamat lain
            c.setRequestProperty("User-Agent", agen);
            c.setDoOutput(true);
            String isi = "username=" + URLEncoder.encode(nama, "UTF-8") + "&password=" + URLEncoder.encode(sandi, "UTF-8");
            c.getOutputStream().write(isi.getBytes(StandardCharsets.UTF_8));
            int kode = c.getResponseCode();
            if (kode >= 500) return pesan("Server sedang mati atau tunnel-nya terputus (kode " + kode + ").");
            if (kode == 200) {
                try (InputStream in = c.getInputStream(); java.util.Scanner s = new java.util.Scanner(in, "UTF-8").useDelimiter("\\A")) {
                    JSONObject j = new JSONObject(s.hasNext() ? s.next() : "");
                    if (j.has("ok")) return j;
                } catch (JSONException e) { /* bukan Kiosk MRK */ }
            }
            return pesan("Link ini bukan server Kiosk MRK, atau programnya perlu diperbarui.");
        } finally {
            c.disconnect();
        }
    }

    private void selesaiMasuk(String tujuan, String nama, JSONObject j) {
        if (isDestroyed()) return;
        putar.setVisibility(View.GONE);
        findViewById(R.id.masuk).setEnabled(true);
        String token = j.optString("token");
        if (!token.matches("[a-f0-9]{64}")) {
            tulisSalah(j.optString("pesan", "Gagal masuk."));
            return;
        }
        server = tujuan;
        simpanan.edit().putString("server", server).putString("username", nama).apply();
        link.setText(server);
        String cookie = COOKIE + "=" + token + "; Path=/; HttpOnly; SameSite=Strict; Max-Age=" + j.optLong("umur") + (server.startsWith("https") ? "; Secure" : "");
        CookieManager cm = CookieManager.getInstance();
        // Cookie lama dibuang, supaya sesi akun atau server sebelumnya tidak terpakai.
        cm.removeAllCookies(x -> cm.setCookie(server, cookie, y -> {
            cm.flush();
            hapusRiwayat = true;
            bukaDashboard();
        }));
    }

    private void tulisSalah(String teks) {
        salah.setText(teks);
        salah.setVisibility(teks == null ? View.GONE : View.VISIBLE);
    }

    // --- Dashboard ---

    private void bukaDashboard() {
        tampilkan(putar);
        web.loadUrl(server + "/dashboard");
    }

    private void siapkanWeb() {
        WebSettings a = web.getSettings();
        a.setJavaScriptEnabled(true);
        a.setDomStorageEnabled(true);
        a.setAllowFileAccess(false);
        a.setAllowContentAccess(false);
        a.setMediaPlaybackRequiresUserGesture(false);
        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
                Uri u = r.getUrl();
                if ((u.getScheme() + "://" + u.getEncodedAuthority()).equalsIgnoreCase(server)) return false;
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, u));
                } catch (ActivityNotFoundException e) { /* tidak ada aplikasi yang bisa membukanya */ }
                return true;
            }

            @Override
            public void onPageStarted(WebView v, String url, android.graphics.Bitmap b) {
                gagalMuat = false;
            }

            @Override
            public void onPageCommitVisible(WebView v, String url) {
                if (gagalMuat || !url.startsWith(server + "/")) return;
                if (!masihMasuk()) { // logout, atau password diganti dari tempat lain
                    CookieManager.getInstance().flush();
                    tampilkanLogin();
                    return;
                }
                if (hapusRiwayat) v.clearHistory();
                hapusRiwayat = false;
                tampilkan(web);
            }

            @Override
            public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                if (r.isForMainFrame()) terputus("Periksa internet HP, lalu coba lagi. Anda tidak perlu login ulang.");
            }

            @Override
            public void onReceivedHttpError(WebView v, WebResourceRequest r, WebResourceResponse j) {
                if (r.isForMainFrame() && j.getStatusCode() >= 500) terputus("Server sedang mati atau tunnel-nya terputus (kode " + j.getStatusCode() + "). Anda tidak perlu login ulang.");
            }

            @Override
            public void onReceivedSslError(WebView v, SslErrorHandler h, SslError e) {
                h.cancel();
                terputus("Sertifikat keamanan server ini tidak sah.");
            }

            @Override
            public boolean onRenderProcessGone(WebView v, RenderProcessGoneDetail d) {
                recreate(); // HP kehabisan memori; tanpa ini aplikasi ikut tertutup
                return true;
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onJsConfirm(WebView v, String url, String teks, JsResult hasil) {
                new AlertDialog.Builder(Utama.this).setMessage(teks)
                    .setPositiveButton("Ya", (d, n) -> hasil.confirm())
                    .setNegativeButton("Batal", (d, n) -> hasil.cancel())
                    .setOnCancelListener(d -> hasil.cancel()).show();
                return true;
            }

            @Override
            public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> penerima, FileChooserParams p) {
                if (penerimaFile != null) penerimaFile.onReceiveValue(null);
                penerimaFile = penerima;
                // Bukan GET_CONTENT: Android baru menggantinya dengan galeri yang membuat video besar gagal dibaca WebView dan nama filenya hilang.
                Intent i = new Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
                    .putExtra(Intent.EXTRA_MIME_TYPES, p.getAcceptTypes())
                    .putExtra(Intent.EXTRA_ALLOW_MULTIPLE, p.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
                try {
                    startActivityForResult(i, PILIH_FILE);
                } catch (ActivityNotFoundException e) {
                    penerimaFile = null;
                    Toast.makeText(Utama.this, "HP ini tidak punya aplikasi pemilih file.", Toast.LENGTH_LONG).show();
                    return false;
                }
                return true;
            }
        });
    }

    private void terputus(String sebab) {
        gagalMuat = true;
        ((TextView) findViewById(R.id.sebab)).setText(sebab);
        tampilkan(putus);
    }

    @Override
    protected void onActivityResult(int kode, int hasil, Intent data) {
        if (kode != PILIH_FILE || penerimaFile == null) return;
        Uri[] pilihan = null;
        if (hasil == RESULT_OK && data != null) {
            ClipData c = data.getClipData();
            if (c != null) {
                pilihan = new Uri[c.getItemCount()];
                for (int i = 0; i < pilihan.length; i++) pilihan[i] = c.getItemAt(i).getUri();
            } else if (data.getData() != null) {
                pilihan = new Uri[] {data.getData()};
            }
        }
        penerimaFile.onReceiveValue(pilihan);
        penerimaFile = null;
    }

    /** Tombol kembali: tutup panel, lalu halaman sebelumnya; dari Beranda aplikasi disembunyikan tanpa logout. */
    @Override
    public void onBackPressed() {
        if (web.getVisibility() != View.VISIBLE) {
            moveTaskToBack(true);
            return;
        }
        web.evaluateJavascript("(d => { if (d) d.close(); return !!d; })(document.querySelector('dialog[open]'))", ada -> {
            if ("true".equals(ada)) return;
            Uri u = Uri.parse(String.valueOf(web.getUrl()));
            String hal = u.getQueryParameter("hal");
            boolean beranda = "/dashboard".equals(u.getPath()) && (hal == null || hal.equals("beranda"));
            if (!beranda && web.canGoBack()) web.goBack();
            else moveTaskToBack(true);
        });
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();
    }

    @Override
    protected void onDestroy() {
        web.destroy();
        super.onDestroy();
    }
}
