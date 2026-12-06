@extends('layouts.operator')

@section('title', 'Sertifikat Siswa')

@section('content')
<div class="ts-page">
    <div class="ts-header">
        <div>
            <h1 class="ts-title">Sertifikat Siswa</h1>
        </div>
        <button type="button" class="ts-btn ts-btn-primary" id="tsOpenIssue">
            <span class="ts-plus">+</span> Terbitkan Sertifikat
        </button>
    </div>

    @if (session('success') || session('sukses'))
        <p class="ts-flash ts-flash-sukses" role="status"
            style="padding:12px 16px;border-radius:12px;margin:0 0 16px;background:#e6f4f1;color:#14524b">
            {{ session('success') ?? session('sukses') }}
        </p>
    @endif
    @if ($errors->any())
        <div class="ts-flash ts-flash-error" role="alert"
             style="padding:12px 16px;border-radius:12px;margin:0 0 16px;background:#fdeceb;color:#8a1f17">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="ts-toolbar">
        <label class="ts-search" for="tsSearch">
            <input id="tsSearch" type="search" placeholder="Cari nama siswa atau projek..." aria-label="Cari sertifikat">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="7.3"></circle><path d="m16.2 16.2 5 5"></path></svg>
        </label>
        <select class="ts-filter" id="tsYearFilter" aria-label="Filter tahun">
            <option value="">Semua tahun</option>
        </select>
    </div>

    <div class="ts-table-wrap">
        <table class="ts-table" id="tsTable">
            <thead>
                <tr>
                    <th>Nama Siswa</th>
                    <th>Nama Projek</th>
                    <th>Tanggal Pengumpulan</th>
                    <th>Tanggal Terbit</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
    <p class="ts-empty-message" id="tsEmptyMessage" hidden>Sertifikat tidak ditemukan.</p>
</div>

<nav class="tj-pagination" id="paginasiSertifikat" aria-label="Halaman daftar sertifikat" hidden></nav>

{{-- Modal Terbitkan: pilih siswa lalu terbitkan --}}
<div class="ts-overlay" id="tsIssueModal" hidden>
    <section class="ts-modal ts-issue-modal" role="dialog" aria-modal="true" aria-labelledby="tsIssueTitle">
        <div class="ts-modal-header ts-issue-header">
            <button type="button" class="t-modal-close" data-ts-close aria-label="Tutup">
                <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" fill="currentColor" class="bi bi-caret-left-fill" viewBox="0 0 16 16">
                    <path d="m3.86 8.753 5.482 4.796c.646.566 1.658.106 1.658-.753V3.204a1 1 0 0 0-1.659-.753l-5.48 4.796a1 1 0 0 0 0 1.506z"/>
                </svg>
            </button>
            <div class="ts-issue-heading">
                <h2 id="tsIssueTitle">Terbitkan Sertifikat</h2>
                <p class="ts-issue-subtitle">
                    Hanya siswa dengan nilai projek <strong>&ge; {{ $nilaiMinimal }}</strong> yang belum punya sertifikat.
                </p>
            </div>
        </div>

        <form id="tsIssueForm" class="ts-issue-form" method="POST" action="{{ route('operator.sertifikat.terbitkan') }}">
            @csrf

            @if ($menunggu->isNotEmpty())
                <div class="ts-issue-toolbar">
                    <input
                        type="text"
                        id="tsIssueSearch"
                        class="ts-issue-search"
                        placeholder="Cari nama siswa, kursus, atau projek..."
                        aria-label="Cari kandidat penerima sertifikat"
                        autocomplete="off"
                    >

                    <div class="ts-issue-select-bar">
                        <label class="ts-issue-select-all" for="tsIssueAll">
                            <input type="checkbox" id="tsIssueAll">
                            <span>Pilih semua (<span id="tsIssueCount">0</span> dipilih)</span>
                        </label>
                    </div>
                </div>
            @endif

            <div class="ts-issue-list" id="tsIssueList" role="group" aria-label="Daftar siswa siap terbit"></div>

            <div class="ts-issue-footer">
                <button class="ts-btn ts-btn-primary" type="submit" id="tsIssueSubmit" disabled>
                    Terbitkan Sertifikat
                </button>
            </div>
        </form>
    </section>
</div>

{{-- Modal Detail --}}
<div class="ts-overlay" id="tsDetailModal" hidden>
    <section class="ts-modal ts-detail-modal" role="dialog" aria-modal="true" aria-labelledby="tsDetailTitle">
        <div class="ts-modal-header">
            <button type="button" class="t-modal-close" data-ts-close aria-label="Tutup">
                <svg xmlns="http://www.w3.org/2000/svg" width="35" height="35" fill="currentColor" class="bi bi-caret-left-fill" viewBox="0 0 16 16">
                <path d="m3.86 8.753 5.482 4.796c.646.566 1.658.106 1.658-.753V3.204a1 1 0 0 0-1.659-.753l-5.48 4.796a1 1 0 0 0 0 1.506z"/>
                </svg>
            </button>
            <h2 id="tsDetailTitle">Detail Sertifikat</h2>
        </div>

        <dl class="ts-detail-list">
            <div>
                <dt>Nama Siswa</dt>
                <dd id="tsDetailStudent">-</dd>
            </div>
            <div>
                <dt>Nama Projek</dt>
                <dd id="tsDetailExam">-</dd>
            </div>
            <div>
                <dt>Nomor Sertifikat</dt>
                <dd id="tsDetailNumber">-</dd>
            </div>
            <div>
                <dt>Status</dt>
                <dd id="tsDetailStatus">-</dd>
            </div>
            <div>
                <dt>Tanggal Pengumpulan</dt>
                <dd id="tsDetailExamDate">-</dd>
            </div>
            <div>
                <dt>Tanggal Terbit</dt>
                <dd id="tsDetailUploadDate">-</dd>
            </div>
        </dl>

        <div class="ts-preview-section">
            <h3>Preview Sertifikat</h3>
            <div id="tsCertificatePreview" class="ts-certificate-preview">
                <p>Preview sertifikat akan ditampilkan di sini.</p>
            </div>
        </div>

        <a class="ts-btn ts-btn-primary ts-btn-full" id="tsDetailFile" href="#" download hidden>
            Download Sertifikat
        </a>

        {{-- Status Terbit -> tombol Cabut. Status Dicabut -> tombol Terbitkan Ulang (nomor tetap sama). --}}
        <form id="tsRevokeForm" method="POST" action="#" style="margin-top:10px" hidden>
            @csrf
            <button type="submit" class="ts-btn ts-btn-full">Cabut Sertifikat</button>
        </form>

        <form id="tsReissueForm" method="POST" action="#" style="margin-top:10px" hidden>
            @csrf
            <button type="submit" class="ts-btn ts-btn-primary ts-btn-full">Terbitkan Ulang</button>
        </form>
    </section>
</div>

<script>
const PER_HALAMAN = 10;
let halSertifikat = 1;

function renderPaginasi(navId, total, halaman, pindah) {
    const nav = document.getElementById(navId);
    if (!nav) return;
    nav.replaceChildren();
    if (!total) { nav.hidden = true; return; }

    const jumlah = Math.ceil(total / PER_HALAMAN);
    // Sembunyikan pagination (termasuk teks "Menampilkan …") kalau cuma 1 halaman
    if (jumlah <= 1) { nav.hidden = true; return; }
    nav.hidden = false;

    const btn = (label, tujuan, { aktif = false, mati = false, aria } = {}) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'tj-pg-btn' + (aktif ? ' active' : '');
        b.textContent = label;
        b.disabled = mati;
        if (aria) b.setAttribute('aria-label', aria);
        if (aktif) b.setAttribute('aria-current', 'page');
        b.addEventListener('click', () => pindah(tujuan));
        return b;
    };

    const grup = document.createElement('div');
    grup.className = 'tj-pg-list';
    grup.appendChild(btn('‹', halaman - 1, { mati: halaman === 1, aria: 'Halaman sebelumnya' }));

    let terakhir = 0;
    for (let i = 1; i <= jumlah; i++) {
        if (i === 1 || i === jumlah || Math.abs(i - halaman) <= 1) {
            if (i - terakhir > 1) {
                const t = document.createElement('span');
                t.className = 'tj-pg-dots';
                t.textContent = '…';
                grup.appendChild(t);
            }
            grup.appendChild(btn(String(i), i, { aktif: i === halaman, aria: `Halaman ${i}` }));
            terakhir = i;
        }
    }

    grup.appendChild(btn('›', halaman + 1, { mati: halaman === jumlah, aria: 'Halaman berikutnya' }));
    nav.appendChild(grup);
}

(() => {
    const byId = (id) => document.getElementById(id);

    const search = byId('tsSearch');
    const yearFilter = byId('tsYearFilter');
    const table = byId('tsTable');
    const tbody = table.querySelector('tbody');
    const emptyMessage = byId('tsEmptyMessage');
    const issueModal = byId('tsIssueModal');
    const detailModal = byId('tsDetailModal');
    const issueForm = byId('tsIssueForm');
    const revokeForm = byId('tsRevokeForm');
    const reissueForm = byId('tsReissueForm');
    const overlays = [issueModal, detailModal];

    const revokeUrlTemplate = "{{ route('operator.sertifikat.cabut', ['sertifikat' => '__ID__']) }}";
    const reissueUrlTemplate = "{{ route('operator.sertifikat.terbit-ulang', ['sertifikat' => '__ID__']) }}";

    const certificates = @json($sertifikat);
    const rowElements = [];

    function addYearOption(year) {
        if (!year) return;
        const exists = [...yearFilter.options].some(option => option.value === year);
        if (!exists) {
            const option = document.createElement('option');
            option.value = year;
            option.textContent = year;
            yearFilter.appendChild(option);
        }
    }

    certificates.forEach(data => {
        const row = document.createElement('tr');
        row.dataset.year = data.year;
        row._certificateData = data;

        const statusLabel = data.status === 'terbit' ? 'Terbit' : 'Dicabut';

        [data.student, data.exam, data.examDate, data.uploadDate, statusLabel].forEach(value => {
            const cell = document.createElement('td');
            cell.textContent = value;
            row.appendChild(cell);
        });

        const actionCell = document.createElement('td');
        const detailButton = document.createElement('button');
        detailButton.type = 'button';
        detailButton.className = 'ts-action';
        detailButton.textContent = 'Detail';

        detailButton.addEventListener('click', () => {
            byId('tsDetailStudent').textContent = data.student;
            byId('tsDetailExam').textContent = data.exam;
            byId('tsDetailNumber').textContent = data.nomor;
            byId('tsDetailStatus').textContent = statusLabel;
            byId('tsDetailExamDate').textContent = data.examDate;
            byId('tsDetailUploadDate').textContent = data.uploadDate;

            const preview = byId('tsCertificatePreview');
            const downloadLink = byId('tsDetailFile');

            preview.replaceChildren();
            downloadLink.hidden = true;
            downloadLink.removeAttribute('href');
            downloadLink.removeAttribute('download');

            if (data.fileUrl && data.fileType === 'application/pdf') {
                const pdf = document.createElement('iframe');
                pdf.src = data.fileUrl;
                pdf.title = 'Preview PDF Sertifikat';
                pdf.style.width = '100%';
                pdf.style.height = '480px';
                pdf.style.border = '0';
                preview.appendChild(pdf);
            } else if (data.fileUrl && ['image/jpeg', 'image/png'].includes(data.fileType)) {
                const img = document.createElement('img');
                img.src = data.fileUrl;
                img.alt = 'Preview Sertifikat';
                img.style.width = '100%';
                img.style.maxHeight = '480px';
                img.style.objectFit = 'contain';
                preview.appendChild(img);
            } else {
                const msg = document.createElement('p');
                msg.textContent = data.status === 'terbit'
                    ? 'Preview tidak tersedia untuk file ini.'
                    : 'Sertifikat ini sedang dicabut, jadi tidak ada file yang bisa ditampilkan.';
                preview.appendChild(msg);
            }

            if (data.downloadUrl) {
                downloadLink.href = data.downloadUrl;
                downloadLink.download = data.fileName || 'sertifikat';
                downloadLink.hidden = false;
            }

            // Terbit -> tombol Cabut; Dicabut -> tombol Terbitkan Ulang
            revokeForm.action = revokeUrlTemplate.replace('__ID__', data.id);
            reissueForm.action = reissueUrlTemplate.replace('__ID__', data.id);
            revokeForm.hidden = data.status !== 'terbit';
            reissueForm.hidden = data.status === 'terbit';

            detailModal._activeRow = row;
            detailModal.hidden = false;
        });

        actionCell.appendChild(detailButton);
        row.appendChild(actionCell);
        rowElements.push(row);
        addYearOption(data.year);
    });

    function filterRows(resetPage = true) {
        if (resetPage) halSertifikat = 1;

        const query = search.value.toLowerCase().trim();
        const year = yearFilter.value;

        const visibleRows = rowElements.filter(row => {
            const matches = row.textContent.toLowerCase().includes(query) &&
                (!year || row.dataset.year === year);
            return matches;
        });

        tbody.replaceChildren();

        const maxPage = Math.ceil(visibleRows.length / PER_HALAMAN) || 1;
        if (halSertifikat > maxPage) halSertifikat = maxPage;

        const start = (halSertifikat - 1) * PER_HALAMAN;
        const end = start + PER_HALAMAN;
        const paginatedRows = visibleRows.slice(start, end);

        paginatedRows.forEach(row => tbody.appendChild(row));

        emptyMessage.hidden = visibleRows.length > 0;
        emptyMessage.textContent = visibleRows.length
            ? ''
            : (certificates.length ? 'Sertifikat tidak ditemukan.' : 'Belum ada sertifikat yang diterbitkan.');

        renderPaginasi('paginasiSertifikat', visibleRows.length, halSertifikat, h => {
            halSertifikat = h;
            filterRows(false);
        });
    }

    search.addEventListener('input', () => filterRows(true));
    yearFilter.addEventListener('change', () => filterRows(true));

    // ---------- Modal Terbitkan ----------
    @php
        $issueCandidates = $menunggu->map(function ($m) {
            $nilai = rtrim(rtrim(number_format((float) $m->nilai, 2, '.', ''), '0'), '.');
            $tgl = \Carbon\Carbon::parse($m->waktu_pengumpulan)->format('d/m/Y');
            return [
                'id' => $m->id_pengumpulan,
                'nama' => $m->nama_siswa,
                'kursus' => $m->nama_kursus,
                'projek' => $m->nama_projek,
                'nilai' => $nilai,
                'tanggal' => $tgl,
            ];
        })->values();
    @endphp
    const issueCandidates = @json($issueCandidates);

    const issueList = byId('tsIssueList');
    const issueSearch = byId('tsIssueSearch');
    const issueAll = byId('tsIssueAll');
    const issueCount = byId('tsIssueCount');
    const issueSubmit = byId('tsIssueSubmit');
    const openIssueBtn = byId('tsOpenIssue');
    const selectedIssueIds = new Set();

    function getFilteredCandidates() {
        const keyword = (issueSearch ? issueSearch.value : '').toLowerCase().trim();
        return issueCandidates.filter(item => {
            if (!keyword) return true;
            const hay = `${item.nama || ''} ${item.kursus || ''} ${item.projek || ''} ${item.nilai || ''} ${item.tanggal || ''}`.toLowerCase();
            return hay.includes(keyword);
        });
    }

    function updateIssueSummary(visibleItems = []) {
        const count = selectedIssueIds.size;
        if (issueCount) issueCount.textContent = count;

        if (issueSubmit) {
            issueSubmit.disabled = count === 0;
            issueSubmit.textContent = count > 0
                ? `Terbitkan Sertifikat (${count})`
                : 'Terbitkan Sertifikat';
        }

        if (issueAll) {
            issueAll.disabled = visibleItems.length === 0;
            issueAll.checked = visibleItems.length > 0 &&
                visibleItems.every(item => selectedIssueIds.has(String(item.id)));
        }
    }

    function renderIssueCandidates() {
        if (!issueList) return;

        const filtered = getFilteredCandidates();
        issueList.replaceChildren();

        if (!issueCandidates.length) {
            const empty = document.createElement('p');
            empty.className = 'ts-issue-empty';
            empty.textContent = 'Belum ada siswa yang memenuhi syarat untuk diterbitkan.';
            issueList.appendChild(empty);
            updateIssueSummary([]);
            return;
        }

        if (!filtered.length) {
            const noMatch = document.createElement('p');
            noMatch.className = 'ts-issue-empty';
            noMatch.textContent = 'Siswa atau projek tidak ditemukan.';
            issueList.appendChild(noMatch);
            updateIssueSummary([]);
            return;
        }

        filtered.forEach(item => {
            const idStr = String(item.id);
            const isChecked = selectedIssueIds.has(idStr);

            const label = document.createElement('label');
            label.className = 'ts-candidate-card' + (isChecked ? ' is-selected' : '');

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'ts-issue-check';
            checkbox.name = 'ids[]';
            checkbox.value = item.id;
            checkbox.checked = isChecked;

            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    selectedIssueIds.add(idStr);
                } else {
                    selectedIssueIds.delete(idStr);
                }
                label.classList.toggle('is-selected', checkbox.checked);
                updateIssueSummary(filtered);
            });

            const body = document.createElement('span');
            body.className = 'ts-candidate-body';

            const top = document.createElement('span');
            top.className = 'ts-candidate-top';

            const nameEl = document.createElement('span');
            nameEl.className = 'ts-candidate-name';
            nameEl.textContent = item.nama;

            const scoreEl = document.createElement('span');
            scoreEl.className = 'ts-candidate-score';
            scoreEl.textContent = `Nilai ${item.nilai}`;

            top.appendChild(nameEl);
            top.appendChild(scoreEl);

            const metaEl = document.createElement('span');
            metaEl.className = 'ts-candidate-meta';
            metaEl.textContent = `${item.kursus} · ${item.projek} · Dikumpulkan ${item.tanggal}`;

            body.appendChild(top);
            body.appendChild(metaEl);

            label.appendChild(checkbox);
            label.appendChild(body);
            issueList.appendChild(label);
        });

        updateIssueSummary(filtered);
    }

    if (openIssueBtn) {
        openIssueBtn.addEventListener('click', () => {
            selectedIssueIds.clear();
            if (issueSearch) issueSearch.value = '';
            renderIssueCandidates();
            issueModal.hidden = false;
            if (issueSearch) {
                setTimeout(() => issueSearch.focus(), 50);
            }
        });
    }

    if (issueSearch) {
        issueSearch.addEventListener('input', renderIssueCandidates);
        issueSearch.addEventListener('search', renderIssueCandidates);
    }

    if (issueAll) {
        issueAll.addEventListener('change', () => {
            const filtered = getFilteredCandidates();
            filtered.forEach(item => {
                const idStr = String(item.id);
                if (issueAll.checked) {
                    selectedIssueIds.add(idStr);
                } else {
                    selectedIssueIds.delete(idStr);
                }
            });
            renderIssueCandidates();
        });
    }

    if (issueForm) {
        issueForm.addEventListener('submit', event => {
            if (selectedIssueIds.size === 0) {
                event.preventDefault();
                alert('Pilih minimal satu siswa terlebih dahulu.');
                return;
            }

            issueForm.querySelectorAll('input[type="hidden"][name="ids[]"]').forEach(el => el.remove());
            const renderedIds = new Set(
                Array.from(issueList ? issueList.querySelectorAll('input[type="checkbox"][name="ids[]"]') : [])
                    .map(cb => cb.value)
            );
            selectedIssueIds.forEach(idVal => {
                if (!renderedIds.has(idVal)) {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'ids[]';
                    hiddenInput.value = idVal;
                    issueForm.appendChild(hiddenInput);
                }
            });

            if (issueSubmit) {
                issueSubmit.disabled = true;
                issueSubmit.textContent = `Menerbitkan (${selectedIssueIds.size})...`;
            }
        });
    }

    // ---------- Cabut ----------
    revokeForm.addEventListener('submit', event => {
        if (!confirm('Cabut sertifikat ini? Siswa tidak bisa melihat atau mengunduhnya lagi. Nomornya tetap tersimpan dan sertifikat bisa diterbitkan ulang.')) {
            event.preventDefault();
        }
    });

    // ---------- Tutup modal ----------
    document.querySelectorAll('[data-ts-close]').forEach(button => {
        button.addEventListener('click', () => {
            button.closest('.ts-overlay').hidden = true;
        });
    });

    overlays.forEach(overlay => {
        overlay.addEventListener('click', event => {
            if (event.target === overlay) overlay.hidden = true;
        });
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            overlays.forEach(overlay => { overlay.hidden = true; });
        }
    });

    filterRows(true);
})();
</script>
@endsection