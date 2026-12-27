package com.nanangmrk.kiosk;

// Jalankan: javac -d /tmp/tes android/app/src/main/java/com/nanangmrk/kiosk/Alamat.java android/tes/TesAlamat.java && java -cp /tmp/tes com.nanangmrk.kiosk.TesAlamat
public class TesAlamat {
    public static void main(String[] a) {
        String[][] benar = {
            {" Kiosk.Contoh.com ", "https://kiosk.contoh.com"},
            {"https://kiosk.contoh.com/dashboard?hal=isi", "https://kiosk.contoh.com"},
            {"192.168.1.15:8001", "http://192.168.1.15:8001"},
            {"http://192.168.1.15:8001/dashboard", "http://192.168.1.15:8001"},
            {"172.20.0.5", "http://172.20.0.5"},
            {"stb.local:8001", "http://stb.local:8001"},
            {"https://orang@kiosk.contoh.com", "https://kiosk.contoh.com"},
        };
        for (String[] b : benar) if (!Alamat.rapikan(b[0]).equals(b[1])) gagal(b[0] + " -> " + Alamat.rapikan(b[0]));
        for (String s : new String[] {"", "kiosk", "http://kiosk.contoh.com", "http://172.32.0.1", "http://10.contoh.com", "http://192.168.1.1.contoh.com", "ftp://192.168.1.1", "javascript://a.b", "a b.com"}) {
            try {
                gagal(s + " diterima sebagai " + Alamat.rapikan(s));
            } catch (IllegalArgumentException e) { /* memang harus ditolak */ }
        }
        System.out.println("alamat OK");
    }

    static void gagal(String s) {
        System.out.println("GAGAL: " + s);
        System.exit(1);
    }
}
