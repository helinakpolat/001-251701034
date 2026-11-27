<?php
// SENİN YAZACAĞIN TEK DOSYA.
// Kara kutudaki kantinle BİREBİR aynı çalışan motoru yaz.
// $s : oyunun şu anki durumu (anahtarlar ortak.php içindeki baslangic() ile aynı kalmalı)
// $a : hamle →  'M' (müşteri)  |  'G' (günü kapat)  |  'T-urun-adet' (ör. 'T-tost-5')
// Dönüş: hamleden sonraki yeni durum.
// Müşteriyi almak için: musteri($s['no'], $sira)   Olay için: olay($s['no'], $sira)
// Kullanabileceğin: $x = $s['no'] % 10;  $y = intdiv($s['no'], 10) % 10;
declare(strict_types=1);

function adim(array $s, string $a): array {
    if ($s['bitti']) {
        return $s;
    }

    if ($a === 'M' && $s['gunluk_musteri'] < 5) {
        $s['gunluk_musteri']++;
        $s['musteri_sira']++;
        $m = musteri($s['no'], $s['musteri_sira']);
        $urun = $m['urun'];
        $u = &$s['urunler'][$urun];
        $fiyat = $u['fiyat'];
        // İndirim, müşterinin alacağı ürünlerin toplamına uygulanır.
        $istenen = $s['yogunluk'] ? 2 : 1;
        $adet = min($istenen, $u['stok']);
        $tutar = $fiyat * $adet;
        if ($m['tip'] === 'Öğrenci' || $m['tip'] === 'Burslu Öğrenci') {
            $tutar = intdiv($tutar * 95, 100);
        }
        $butceYetmedi = $adet > 0 && $m['butce'] < $tutar;
        if ($butceYetmedi) {
            $adet = 0;
        }
        $kesinti = $s['elektrik'] > 0;
        // Kesinti sırasında bekleyen yoğunluk bir sonraki müşteriye kalır.
        if ($kesinti) {
            $adet = 0;
            $s['elektrik']--;
        } else {
            $s['yogunluk'] = false;
        }

        $mesaj = "👤 {$m['ad']} ({$m['tip']}, bütçe {$m['butce']} TL) {$u['ad']} istiyor";
        if ($adet > 0) {
            $u['stok'] -= $adet;
            $s['kasa'] += $tutar;
            $s['ret_sayac'][$urun] = 0;
            $s['memnuniyet'] = min(100, $s['memnuniyet'] + 1);
            $s['seri']++;
            if ($s['seri'] % 3 === 0) {
                $s['kasa'] += 10;
            }
            if ($u['stok'] <= 3 && !$s['zam'][$urun]) {
                $u['fiyat'] += 5;
                $s['zam'][$urun] = true;
            }
            $s['log'][] = $mesaj . " → Satış: $adet adet";
        } else {
            $s['seri'] = 0;
            $s['gunluk_ret']++;
            $ceza = $kesinti ? 8 : ($u['stok'] === 0 ? 4 : 3);
            $s['memnuniyet'] = max(0, $s['memnuniyet'] - $ceza);
            if (!$kesinti && $butceYetmedi) {
                $s['ret_sayac'][$urun]++;
                if ($s['ret_sayac'][$urun] >= 2) {
                    $u['fiyat'] = max(1, $u['fiyat'] - intdiv($u['fiyat'], 10));
                    $s['ret_sayac'][$urun] = 0;
                }
            }
            $s['log'][] = $mesaj . ' → Satış yok';
        }
        unset($u);

        if ($s['memnuniyet'] === 0) {
            $s['bitti'] = true;
            return $s;
        }
        $olay = olay($s['no'], $s['musteri_sira']);
        if ($olay === 'elektrik') {
            $s['elektrik'] = 2;
            $s['log'][] = '⚡ Elektrik kesintisi';
        } elseif ($olay === 'yogunluk') {
            $s['yogunluk'] = true;
            $s['log'][] = '👥 Öğle yoğunluğu';
        } elseif ($olay === 'tedarik') {
            $anahtarlar = array_keys($s['urunler']);
            $enCok = $anahtarlar[0];
            for ($i = 1; $i < count($anahtarlar); $i++) {
                $k = $anahtarlar[$i];
                if ($s['urunler'][$k]['stok'] > $s['urunler'][$enCok]['stok']) {
                    $enCok = $k;
                }
            }
            $s['urunler'][$enCok]['stok'] = max(0, $s['urunler'][$enCok]['stok'] - 2);
            $s['log'][] = '📦 Tedarik sorunu';
        } elseif ($olay === 'bahsis') {
            $s['kasa'] += $s['memnuniyet'] >= 80 ? 20 : 5;
            $s['log'][] = '😊 Memnun müşteri';
        }
    } elseif (preg_match('/^T-([a-z]+)-([0-9]+)$/D', $a, $parca) && isset($s['urunler'][$parca[1]])) {
        $urun = $parca[1];
        $istenen = max(1, min(10, (int) $parca[2]));
        $maliyet = $s['urunler'][$urun]['fiyat'] * 2;
        if ($istenen >= 5) {
            $maliyet = max(1, intdiv($maliyet * 80, 100));
        }
        $adet = min($istenen, max(0, intdiv($s['kasa'], $maliyet)));
        $s['kasa'] -= $adet * $maliyet;
        $s['urunler'][$urun]['stok'] += $adet;
        $s['log'][] = "🚚 {$s['urunler'][$urun]['ad']} tedarik: $adet adet";
    } elseif ($a === 'G' && $s['gunluk_musteri'] >= 5) {
        // Tost ve hamburgerde tek sayılı stokun büyük yarısı ertesi güne kalır.
        $s['kasa'] -= 50 + 10 * $s['gun'];
        foreach (['tost', 'hamburger'] as $urun) {
            $s['urunler'][$urun]['stok'] = intdiv($s['urunler'][$urun]['stok'] + 1, 2);
        }
        if ($s['gunluk_ret'] === 0) {
            $s['memnuniyet'] = min(100, $s['memnuniyet'] + 3);
        } elseif ($s['gunluk_ret'] >= 2) {
            $s['memnuniyet'] = max(0, $s['memnuniyet'] - 5);
        }
        $s['log'][] = "🌙 Gün {$s['gun']} kapandı";
        $s['gunluk_musteri'] = 0;
        $s['gunluk_ret'] = 0;
        $s['elektrik'] = 0;
        $s['yogunluk'] = false;
        $s['seri'] = 0;
        // Gün giderinden sonra kasa tam 0 TL ise kantin ertesi gün açılabilir.
        if ($s['gun'] >= 5 || $s['kasa'] < 0 || $s['memnuniyet'] <= 0) {
            $s['bitti'] = true;
            $s['kazandi'] = $s['gun'] === 5 && $s['kasa'] >= 1000 && $s['memnuniyet'] >= 60;
        } else {
            $s['gun']++;
        }
    }
    return $s;
}
