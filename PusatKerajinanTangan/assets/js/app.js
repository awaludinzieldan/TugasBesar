/**
 * Skrip interaktif ringan (vanilla JavaScript) untuk RumahKriya.
 */

document.addEventListener('DOMContentLoaded', function () {
  // 0. Tombol buka/tutup lihat kata sandi
  const passwordToggles = document.querySelectorAll('[data-toggle-password]');
  passwordToggles.forEach(function (btn) {
    btn.addEventListener('click', function () {
      const targetId = btn.getAttribute('data-toggle-password');
      const input = targetId ? document.getElementById(targetId) : null;
      if (!input) return;

      const sedangTerlihat = input.getAttribute('type') === 'text';
      input.setAttribute('type', sedangTerlihat ? 'password' : 'text');
      btn.setAttribute('aria-label', sedangTerlihat ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
      btn.setAttribute('title', sedangTerlihat ? 'Lihat kata sandi' : 'Tutup kata sandi');

      const iconShow = btn.querySelector('.icon-eye-open');
      const iconHide = btn.querySelector('.icon-eye-closed');
      if (iconShow && iconHide) {
        iconShow.style.display = sedangTerlihat ? 'block' : 'none';
        iconHide.style.display = sedangTerlihat ? 'none' : 'block';
      }
    });
  });

  // 0b. Tampilkan opsi cakupan sanggar saat memilih peran "Perajin"
  const selPeranAkun = document.querySelector('[data-toggle-perajin-target]');
  if (selPeranAkun) {
    const targetGroup = document.querySelector(selPeranAkun.getAttribute('data-toggle-perajin-target'));
    const selectPerajin = targetGroup ? targetGroup.querySelector('select') : null;
    const syncPerajinField = function () {
      if (!targetGroup) return;
      const isPerajin = selPeranAkun.value === 'Perajin';
      targetGroup.style.display = isPerajin ? '' : 'none';
      if (selectPerajin) {
        selectPerajin.required = false;
        if (!isPerajin) selectPerajin.value = '';
      }
    };
    selPeranAkun.addEventListener('change', syncPerajinField);
    syncPerajinField();
  }

  // 1. Toggle sidebar pada layar kecil
  const menuToggle = document.getElementById('menuToggle');
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');

  if (menuToggle && sidebar && backdrop) {
    const tutupSidebar = function () {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    };
    menuToggle.addEventListener('click', function () {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    });
    backdrop.addEventListener('click', tutupSidebar);
  }

  // 2. Pencarian cepat di tabel (tanpa muat ulang halaman)
  const searchInputs = document.querySelectorAll('[data-table-search]');
  searchInputs.forEach(function (input) {
    const targetSelector = input.getAttribute('data-table-search');
    const table = document.querySelector(targetSelector);
    if (!table) return;

    const filterRows = function () {
      const keyword = input.value.trim().toLowerCase();
      const rows = table.querySelectorAll('tbody tr[data-search]');
      let visibleCount = 0;

      rows.forEach(function (row) {
        const hay = (row.getAttribute('data-search') || '').toLowerCase();
        const match = keyword === '' || hay.indexOf(keyword) !== -1;
        row.style.display = match ? '' : 'none';
        if (match) visibleCount++;
      });

      const emptyRow = table.querySelector('tbody tr.js-empty-row');
      if (emptyRow) {
        emptyRow.style.display = visibleCount === 0 ? '' : 'none';
      }
    };

    input.addEventListener('input', filterRows);
  });

  // 3. Sinkronisasi otomatis perajin saat memilih produk di formulir Penerimaan Barang
  const selectProdukMasuk = document.getElementById('penerimaan_id_produk');
  const selectPerajinMasuk = document.getElementById('penerimaan_id_perajin');
  const infoStokMasuk = document.getElementById('penerimaan_info_stok');

  if (selectProdukMasuk && selectPerajinMasuk) {
    const perbaruiInfoPenerimaan = function () {
      const opt = selectProdukMasuk.options[selectProdukMasuk.selectedIndex];
      if (!opt || !opt.value) {
        if (infoStokMasuk) infoStokMasuk.textContent = 'Pilih produk untuk melihat stok tercatat saat ini.';
        return;
      }
      const idPerajin = opt.getAttribute('data-perajin') || '';
      const stok = opt.getAttribute('data-stok') || '0';
      const satuan = opt.getAttribute('data-satuan') || '';

      if (idPerajin && selectPerajinMasuk.value === '') {
        selectPerajinMasuk.value = idPerajin;
      } else if (idPerajin && selectProdukMasuk.dataset.autoSync === '1') {
        selectPerajinMasuk.value = idPerajin;
      }

      if (infoStokMasuk) {
        infoStokMasuk.textContent = 'Stok tercatat saat ini: ' + stok + ' ' + satuan + '.';
      }
    };

    selectProdukMasuk.addEventListener('change', function () {
      selectProdukMasuk.dataset.autoSync = '1';
      perbaruiInfoPenerimaan();
    });
    perbaruiInfoPenerimaan();
  }

  // 4. Kasir Penjualan Multi-Item (Penghitungan subtotal & total bayar otomatis)
  const kasirBody = document.getElementById('kasirItemsBody');
  const btnTambahItem = document.getElementById('btnTambahItem');
  const totalBayarEl = document.getElementById('kasirGrandTotal');
  const kasirForm = document.getElementById('formKasirPenjualan');

  if (kasirBody && btnTambahItem && totalBayarEl) {
    const formatRp = function (angka) {
      return 'Rp ' + Math.round(angka).toLocaleString('id-ID');
    };

    const hitungSemuaBaris = function () {
      let grandTotal = 0;
      const rows = kasirBody.querySelectorAll('tr.kasir-row');
      const jumlahPerProduk = {};

      // Kumpulkan total jumlah per produk untuk deteksi stok jika produk sama dipilih > 1 baris
      rows.forEach(function (row) {
        const sel = row.querySelector('.kasir-produk');
        const qtyInput = row.querySelector('.kasir-qty');
        const idProd = sel ? sel.value : '';
        const qty = parseInt(qtyInput ? qtyInput.value : '0', 10) || 0;
        if (idProd && qty > 0) {
          jumlahPerProduk[idProd] = (jumlahPerProduk[idProd] || 0) + qty;
        }
      });

      rows.forEach(function (row) {
        const sel = row.querySelector('.kasir-produk');
        const qtyInput = row.querySelector('.kasir-qty');
        const hargaCell = row.querySelector('.kasir-harga');
        const stokCell = row.querySelector('.kasir-stok');
        const subtotalCell = row.querySelector('.kasir-subtotal');
        const warnEl = row.querySelector('.stok-warning-text');

        const opt = sel.options[sel.selectedIndex];
        const harga = opt && opt.value ? parseFloat(opt.getAttribute('data-harga') || '0') : 0;
        const stok = opt && opt.value ? parseInt(opt.getAttribute('data-stok') || '0', 10) : 0;
        const satuan = opt && opt.value ? (opt.getAttribute('data-satuan') || '') : '';
        const qty = parseInt(qtyInput.value || '0', 10) || 0;

        hargaCell.textContent = opt && opt.value ? formatRp(harga) : '-';
        stokCell.textContent = opt && opt.value ? (stok + ' ' + satuan) : '-';

        const subtotal = (opt && opt.value && qty > 0) ? harga * qty : 0;
        subtotalCell.textContent = formatRp(subtotal);
        grandTotal += subtotal;

        if (warnEl) {
          warnEl.textContent = '';
          if (opt && opt.value) {
            const totalDiminta = jumlahPerProduk[opt.value] || qty;
            if (stok <= 0) {
              warnEl.textContent = 'Stok produk ini habis.';
            } else if (qty <= 0) {
              warnEl.textContent = 'Jumlah harus lebih dari 0.';
            } else if (totalDiminta > stok) {
              warnEl.textContent = 'Total diminta (' + totalDiminta + ') melebihi stok (' + stok + ').';
            }
          }
        }
      });

      totalBayarEl.textContent = formatRp(grandTotal);
      perbaruiTombolHapus();
    };

    const perbaruiTombolHapus = function () {
      const rows = kasirBody.querySelectorAll('tr.kasir-row');
      rows.forEach(function (row) {
        const btnHapus = row.querySelector('.btn-hapus-baris');
        if (btnHapus) {
          btnHapus.disabled = rows.length <= 1;
        }
      });
    };

    const bindRowEvents = function (row) {
      const sel = row.querySelector('.kasir-produk');
      const qty = row.querySelector('.kasir-qty');
      const btnHapus = row.querySelector('.btn-hapus-baris');

      if (sel) sel.addEventListener('change', hitungSemuaBaris);
      if (qty) qty.addEventListener('input', hitungSemuaBaris);
      if (btnHapus) {
        btnHapus.addEventListener('click', function () {
          if (kasirBody.querySelectorAll('tr.kasir-row').length > 1) {
            row.remove();
            hitungSemuaBaris();
          }
        });
      }
    };

    kasirBody.querySelectorAll('tr.kasir-row').forEach(bindRowEvents);

    btnTambahItem.addEventListener('click', function () {
      const firstRow = kasirBody.querySelector('tr.kasir-row');
      if (!firstRow) return;
      const newRow = firstRow.cloneNode(true);
      const sel = newRow.querySelector('.kasir-produk');
      const qty = newRow.querySelector('.kasir-qty');
      const warn = newRow.querySelector('.stok-warning-text');

      if (sel) sel.value = '';
      if (qty) qty.value = '1';
      if (warn) warn.textContent = '';

      kasirBody.appendChild(newRow);
      bindRowEvents(newRow);
      hitungSemuaBaris();
    });

    if (kasirForm) {
      kasirForm.addEventListener('submit', function (ev) {
        const rows = kasirBody.querySelectorAll('tr.kasir-row');
        let adaItemValid = false;
        const agregat = {};

        for (let i = 0; i < rows.length; i++) {
          const sel = rows[i].querySelector('.kasir-produk');
          const qtyInput = rows[i].querySelector('.kasir-qty');
          const idProd = sel ? sel.value : '';
          const qty = parseInt(qtyInput ? qtyInput.value : '0', 10) || 0;

          if (idProd !== '') {
            adaItemValid = true;
            if (qty <= 0) {
              ev.preventDefault();
              alert('Jumlah terjual setiap item harus lebih dari 0.');
              qtyInput.focus();
              return;
            }
            const opt = sel.options[sel.selectedIndex];
            const stok = parseInt(opt.getAttribute('data-stok') || '0', 10);
            const nama = opt.getAttribute('data-nama') || idProd;
            agregat[idProd] = {
              qty: (agregat[idProd] ? agregat[idProd].qty : 0) + qty,
              stok: stok,
              nama: nama
            };
          }
        }

        if (!adaItemValid) {
          ev.preventDefault();
          alert('Pilih minimal satu produk kerajinan sebelum menyimpan transaksi.');
          return;
        }

        for (const id in agregat) {
          if (agregat[id].qty > agregat[id].stok) {
            ev.preventDefault();
            alert('Stok "' + agregat[id].nama + '" tidak mencukupi. Tersedia: ' + agregat[id].stok + ', diminta: ' + agregat[id].qty + '.');
            return;
          }
        }
      });
    }

    hitungSemuaBaris();
  }

  // 5. Tombol Pilih cepat & auto-saran jumlah di halaman Barang Perlu Restok
  const selRestokProduk = document.getElementById('restok_id_produk');
  const inpRestokJumlah = document.getElementById('restok_jumlah_diminta');

  if (selRestokProduk && inpRestokJumlah) {
    selRestokProduk.addEventListener('change', function () {
      const opt = selRestokProduk.options[selRestokProduk.selectedIndex];
      const saran = opt ? parseInt(opt.getAttribute('data-saran') || '0', 10) : 0;
      if (saran > 0 && inpRestokJumlah.value === '') {
        inpRestokJumlah.value = String(saran);
      }
    });
  }

  const btnsPilihRestok = document.querySelectorAll('.btn-pilih-restok');
  btnsPilihRestok.forEach(function (btn) {
    btn.addEventListener('click', function () {
      const prodId = btn.getAttribute('data-produk-id') || '';
      const saran = btn.getAttribute('data-saran-qty') || '5';
      if (selRestokProduk && prodId) {
        selRestokProduk.value = prodId;
      }
      if (inpRestokJumlah) {
        inpRestokJumlah.value = saran;
        inpRestokJumlah.focus();
      }
    });
  });

  // Helper escape HTML untuk pembaruan tabel real-time
  const escapeHtml = function (str) {
    return String(str === null || str === undefined ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  };

  // 6. Pembaruan Real-Time Riwayat Transaksi Kasir Terbaru
  const kasirRealtimeCard = document.querySelector('[data-kasir-realtime-url]');
  if (kasirRealtimeCard) {
    const realtimeUrl = kasirRealtimeCard.getAttribute('data-kasir-realtime-url');
    const tbodyKasir = document.getElementById('tbodyRiwayatPenjualan');
    const lastUpdateEl = document.getElementById('kasirLastUpdate');
    const liveTrxEl = document.getElementById('kasirLiveJumlahTrx');
    const liveUnitEl = document.getElementById('kasirLiveTotalUnit');
    const liveOmzetEl = document.getElementById('kasirLiveOmzet');
    const searchKasirInput = document.getElementById('searchRiwayatPenjualan');

    const muatRiwayatKasir = function () {
      if (!realtimeUrl || document.hidden) return;
      fetch(realtimeUrl, { cache: 'no-store', credentials: 'same-origin' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data || !Array.isArray(data.transaksi)) return;

          if (lastUpdateEl && data.server_time) {
            lastUpdateEl.textContent = data.server_time;
          }
          if (data.summary_hari_ini) {
            if (liveTrxEl) liveTrxEl.textContent = String(data.summary_hari_ini.jumlah_trx || 0);
            if (liveUnitEl) liveUnitEl.textContent = Number(data.summary_hari_ini.total_unit || 0).toLocaleString('id-ID') + ' unit';
            if (liveOmzetEl) liveOmzetEl.textContent = data.summary_hari_ini.omzet_fmt || 'Rp 0';
          }

          if (tbodyKasir) {
            if (data.transaksi.length === 0) {
              tbodyKasir.innerHTML = '<tr><td colspan="8" class="empty-state">Belum ada transaksi penjualan tercatat.</td></tr>';
            } else {
              let html = '';
              data.transaksi.forEach(function (trx) {
                const keyword = (trx.id_transaksi + ' ' + trx.metode_bayar + ' ' + trx.tanggal_raw + ' ' + trx.kasir_oleh + ' ' + trx.ringkasan_item);
                html += '<tr data-search="' + escapeHtml(keyword) + '">'
                  + '<td><span class="kode-id">' + escapeHtml(trx.id_transaksi) + '</span></td>'
                  + '<td>' + escapeHtml(trx.tanggal_fmt) + '</td>'
                  + '<td>' + escapeHtml(trx.kasir_oleh) + '</td>'
                  + '<td><span class="badge badge-neutral">' + escapeHtml(trx.metode_bayar) + '</span></td>'
                  + '<td style="max-width: 260px; font-size: 12.5px; color: var(--text-muted);">' + escapeHtml(trx.ringkasan_item || '-') + '</td>'
                  + '<td class="text-right num">' + Number(trx.total_unit || 0) + ' unit (' + Number(trx.jumlah_baris || 0) + ' jenis)</td>'
                  + '<td class="text-right num"><strong>' + escapeHtml(trx.total_bayar_fmt) + '</strong></td>'
                  + '<td><a href="' + escapeHtml(trx.nota_url) + '" class="btn btn-secondary btn-sm">Lihat / Cetak</a></td>'
                  + '</tr>';
              });
              html += '<tr class="js-empty-row" style="display: none;"><td colspan="8" class="empty-state">Tidak ada transaksi yang cocok dengan pencarian.</td></tr>';
              tbodyKasir.innerHTML = html;

              if (searchKasirInput && searchKasirInput.value.trim() !== '') {
                searchKasirInput.dispatchEvent(new Event('input'));
              }
            }
          }
        })
        .catch(function () {});
    };

    setInterval(muatRiwayatKasir, 4000);
  }

  // 7. Pembaruan Real-Time Laporan Penjualan Sesuai Pesanan Kasir
  const laporanContainer = document.getElementById('laporanRealtimeContainer');
  if (laporanContainer) {
    const laporanUrl = laporanContainer.getAttribute('data-laporan-realtime-url');
    const lastUpdateEl = document.getElementById('laporanLastUpdate');
    const jumlahTrxEl = document.getElementById('laporanJumlahTransaksi');
    const totalUnitEl = document.getElementById('laporanTotalUnit');
    const totalBarisEl = document.getElementById('laporanTotalBaris');
    const grandTotalEl = document.getElementById('laporanGrandTotal');
    const tbodyLaporan = document.getElementById('laporanTableBody');
    const tfootLaporan = document.getElementById('laporanTableFoot');
    const footUnitEl = document.getElementById('laporanFootUnit');
    const footGrandTotalEl = document.getElementById('laporanFootGrandTotal');

    const muatLaporanRealtime = function () {
      if (!laporanUrl || document.hidden) return;
      fetch(laporanUrl, { cache: 'no-store', credentials: 'same-origin' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data || !Array.isArray(data.rows)) return;

          if (lastUpdateEl && data.server_time) {
            lastUpdateEl.textContent = data.server_time;
          }
          const unitFormatted = Number(data.total_unit_terjual || 0).toLocaleString('id-ID') + ' unit';
          if (jumlahTrxEl) jumlahTrxEl.textContent = String(data.jumlah_transaksi || 0);
          if (totalUnitEl) totalUnitEl.textContent = unitFormatted;
          if (totalBarisEl) totalBarisEl.textContent = String(data.total_baris || 0);
          if (grandTotalEl) grandTotalEl.textContent = data.grand_total_fmt || 'Rp 0';
          if (footUnitEl) footUnitEl.textContent = unitFormatted;
          if (footGrandTotalEl) footGrandTotalEl.textContent = data.grand_total_fmt || 'Rp 0';

          if (tbodyLaporan) {
            if (data.rows.length === 0) {
              tbodyLaporan.innerHTML = '<tr><td colspan="8" class="empty-state">Tidak ada pesanan penjualan yang diterima kasir pada filter ini.</td></tr>';
              if (tfootLaporan) tfootLaporan.style.display = 'none';
            } else {
              let html = '';
              data.rows.forEach(function (r) {
                html += '<tr>'
                  + '<td><a href="' + escapeHtml(r.nota_url) + '" class="kode-id">' + escapeHtml(r.id_transaksi) + '</a></td>'
                  + '<td>' + escapeHtml(r.tanggal_fmt) + '</td>'
                  + '<td>' + escapeHtml(r.kasir_oleh) + '</td>'
                  + '<td><span class="badge badge-neutral">' + escapeHtml(r.metode_bayar) + '</span></td>'
                  + '<td><strong>' + escapeHtml(r.nama_produk) + '</strong> <span style="font-size: 12px; color: var(--text-muted);">(' + escapeHtml(r.id_produk) + ')</span></td>'
                  + '<td class="text-right num">' + Number(r.jumlah_terjual || 0) + ' ' + escapeHtml(r.satuan) + '</td>'
                  + '<td class="text-right num">' + escapeHtml(r.harga_satuan_fmt) + '</td>'
                  + '<td class="text-right num"><strong>' + escapeHtml(r.subtotal_fmt) + '</strong></td>'
                  + '</tr>';
              });
              tbodyLaporan.innerHTML = html;
              if (tfootLaporan) tfootLaporan.style.display = '';
            }
          }
        })
        .catch(function () {});
    };

    setInterval(muatLaporanRealtime, 4000);
  }
});
