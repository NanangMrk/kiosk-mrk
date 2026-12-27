package com.nanangmrk.kiosk;

import java.net.URI;
import java.util.Locale;

/** Merapikan link yang diketik pengguna. */
final class Alamat {
    /** Mengembalikan "https://domain" atau "http://ip:port", atau IllegalArgumentException berisi pesan untuk pengguna. */
    static String rapikan(String ketikan) {
        String t = ketikan.trim();
        if (t.isEmpty()) throw new IllegalArgumentException("Isi link server dulu.");
        boolean adaSkema = t.contains("://");
        URI u;
        try {
            u = new URI(adaSkema ? t : "x://" + t);
        } catch (Exception e) {
            throw new IllegalArgumentException("Link belum benar. Contoh: kiosk.domainanda.com");
        }
        String host = u.getHost(), skema = u.getScheme().toLowerCase(Locale.ROOT);
        if (host == null || !host.contains(".") && !host.equalsIgnoreCase("localhost")) {
            throw new IllegalArgumentException("Link belum benar. Contoh: kiosk.domainanda.com");
        }
        host = host.toLowerCase(Locale.ROOT);
        if (!adaSkema) skema = lokal(host) ? "http" : "https";
        if (!skema.equals("http") && !skema.equals("https")) throw new IllegalArgumentException("Link harus diawali https://");
        // Lewat HTTP, password bisa dibaca orang lain di jalan.
        if (skema.equals("http") && !lokal(host)) throw new IllegalArgumentException("Link internet harus memakai https://, bukan http://");
        return skema + "://" + host + (u.getPort() == -1 ? "" : ":" + u.getPort());
    }

    static boolean lokal(String host) {
        return host.equals("localhost") || host.endsWith(".local")
            || host.matches("(127|10)(\\.\\d{1,3}){3}|192\\.168(\\.\\d{1,3}){2}|172\\.(1[6-9]|2\\d|3[01])(\\.\\d{1,3}){2}");
    }
}
