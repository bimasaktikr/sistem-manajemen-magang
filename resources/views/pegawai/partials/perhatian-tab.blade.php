@php
    $attentionList = $attentionStudentsPayload ?? collect();
    $attentionTotal = $attentionList->count();
    $readyForCertCount = $attentionList->where('is_complete', true)->count();
    $incompleteProgressCount = $attentionTotal - $readyForCertCount;
@endphp

<div class="space-y-5">
    <!-- Header Ringkasan Perhatian -->
    <div class="card p-5 bg-white border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-2.5 flex-wrap">
                <h2 class="text-base font-bold text-gray-900">Perhatian &amp; Penyelesaian Magang</h2>
                @if($attentionTotal > 0)
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                        {{ $attentionTotal }} Perlu Tindak Lanjut
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        Semua Tuntas
                    </span>
                @endif
            </div>
            <p class="text-xs text-gray-500 leading-relaxed">
                Daftar peserta yang masa magangnya sudah berakhir tetapi berkas progres bulanan belum lengkap/disetujui atau sertifikat belum diterbitkan.
            </p>
        </div>

        @if($attentionTotal > 0)
        <div class="flex items-center gap-2 flex-wrap shrink-0 text-xs">
            <div class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-900">
                <span class="font-bold">{{ $incompleteProgressCount }}</span> Menunggu Progres
            </div>
            <div class="px-3 py-2 rounded-xl bg-blue-50 border border-blue-200 text-blue-900">
                <span class="font-bold">{{ $readyForCertCount }}</span> Siap Terbit Sertifikat
            </div>
        </div>
        @endif
    </div>

    @if($attentionTotal === 0)
    <!-- Empty State -->
    <div class="card p-10 bg-white border border-gray-100 text-center space-y-2.5">
        <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center mx-auto text-lg" aria-hidden="true">
            <i class="fa-solid fa-circle-check"></i>
        </div>
        <h3 class="text-sm font-bold text-gray-900">Tidak Ada Peserta yang Memerlukan Perhatian</h3>
        <p class="text-xs text-gray-500 max-w-md mx-auto leading-relaxed">
            Seluruh peserta yang telah menyelesaikan periode magang sudah melengkapi progres bulanan dan menerima sertifikat.
        </p>
    </div>
    @else
    <!-- Master-Detail Layout: Daftar Peserta (Kiri) + Progres, Pesan Apresiasi, Sertifikat (Kanan) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 items-start gap-5">
        <!-- Kolom Kiri: Daftar Peserta Perlu Perhatian -->
        <div class="lg:col-span-4 card bg-white border border-gray-100 overflow-hidden">
            <div class="p-4 border-b border-gray-100 space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold text-gray-900 uppercase tracking-wider">Daftar Peserta</h3>
                    <span id="perhatianCountBadge" class="text-[11px] font-semibold text-gray-500">{{ $attentionTotal }} Peserta</span>
                </div>
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass text-gray-400 text-xs absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
                    <input type="text" id="searchPerhatianStudentInput" oninput="filterPerhatianStudentList()"
                        placeholder="Cari nama atau kampus..."
                        aria-label="Cari peserta dalam daftar perhatian"
                        class="w-full pl-8 pr-3 py-2 text-xs bg-gray-50 border border-gray-200 rounded-lg text-gray-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-gray-900/15 focus:border-gray-900">
                </div>
            </div>

            <div class="divide-y divide-gray-100 max-h-[600px] overflow-y-auto custom-scrollbar">
                @foreach($attentionList as $idx => $st)
                <button type="button"
                    onclick="selectPerhatianStudent({{ $st['id'] }})"
                    id="perhatian-item-{{ $st['id'] }}"
                    data-name="{{ strtolower($st['name']) }}"
                    data-inst="{{ strtolower($st['institution']) }}"
                    class="perhatian-student-item cursor-pointer w-full text-left p-4 hover:bg-gray-50 transition flex flex-col gap-2 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-gray-900 {{ $idx === 0 ? 'bg-amber-50/50 border-l-3 border-amber-500' : '' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-gray-900 truncate">{{ $st['name'] }}</div>
                            <div class="text-[11px] text-gray-500 truncate">{{ $st['institution'] }}</div>
                        </div>
                        @if($st['is_complete'])
                            <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                Siap Sertifikat
                            </span>
                        @else
                            <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                {{ $st['approved_count'] }}/{{ $st['total_months'] }} Bulan
                            </span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between text-[10px] text-gray-500">
                        <span class="truncate pr-2">{{ $st['division'] }}</span>
                        <span class="shrink-0 font-medium text-gray-600">Selesai: {{ $st['end_date'] }}</span>
                    </div>
                </button>
                @endforeach
            </div>
        </div>

        <!-- Kolom Kanan: Detail Progres Bulanan, Pesan Apresiasi & Penerbitan Sertifikat -->
        <div class="lg:col-span-8 space-y-4">
            <!-- Header Info Peserta Terpilih -->
            <div class="card p-5 bg-white border border-gray-100 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                    <div>
                        <h3 id="perhatianDetailName" class="text-base font-bold text-gray-900">-</h3>
                        <p id="perhatianDetailSub" class="text-xs text-gray-500 mt-0.5">-</p>
                    </div>
                    <div id="perhatianDetailBadge" class="text-xs font-semibold shrink-0"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-3 border-t border-gray-100 text-xs">
                    <div class="p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-gray-500 block">Divisi</span>
                        <strong id="perhatianDetailDivision" class="text-gray-900 mt-0.5 block">-</strong>
                    </div>
                    <div class="p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-gray-500 block">Periode Magang</span>
                        <strong id="perhatianDetailPeriod" class="text-gray-900 mt-0.5 block">-</strong>
                    </div>
                    <div class="p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-gray-500 block">Kontak</span>
                        <strong id="perhatianDetailPhone" class="text-gray-900 mt-0.5 block">-</strong>
                    </div>
                </div>
            </div>

            <!-- 1. Berkas Progres Bulanan -->
            <div class="card bg-white border border-gray-100 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-file-lines text-teal-600 text-sm" aria-hidden="true"></i>
                        <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wider">Berkas Progres Bulanan</h4>
                    </div>
                    <span id="perhatianMonthsSummary" class="text-[11px] font-medium text-gray-500">-</span>
                </div>
                <div id="perhatianMonthsContainer" class="divide-y divide-gray-100"></div>
            </div>

            <!-- 2. Pesan Apresiasi Akhir -->
            <div class="card p-5 bg-white border border-gray-100 space-y-3">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-message text-teal-600 text-sm" aria-hidden="true"></i>
                        <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wider">Pesan Apresiasi Akhir</h4>
                    </div>
                    <span id="perhatianMsgStatus" class="text-[11px] text-gray-500"></span>
                </div>
                <form id="perhatianFinalMessageForm" method="POST" action="" class="space-y-3">
                    @csrf
                    <div>
                        <label for="perhatianInputFinalMessage" class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Pesan Apresiasi untuk Peserta (Opsional)
                        </label>
                        <textarea id="perhatianInputFinalMessage" name="final_message" rows="3" maxlength="1000"
                            placeholder="Tuliskan pesan apresiasi, kesan, atau evaluasi akhir untuk peserta..."
                            class="w-full px-3 py-2 text-xs text-gray-900 border border-gray-200 rounded-xl bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-gray-900/15 focus:border-gray-900"></textarea>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit"
                            class="cursor-pointer px-4 py-2 rounded-xl bg-gray-900 hover:bg-black text-white text-xs font-semibold transition flex items-center gap-1.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-900">
                            <i class="fa-solid fa-floppy-disk text-[11px]" aria-hidden="true"></i>
                            <span>Simpan Pesan Apresiasi</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- 3. Penerbitan Sertifikat Magang -->
            <div class="card p-5 bg-white border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wider">Sertifikat Magang</h4>
                        <span id="perhatianCertBadge"></span>
                    </div>
                    <p id="perhatianCertStatusText" class="text-xs font-semibold text-gray-800">-</p>
                    <p id="perhatianCertInfo" class="text-[11px] text-gray-500">-</p>
                </div>
                <div class="shrink-0">
                    <button type="button" id="btnPerhatianIssueCert" onclick="issueCertFromPerhatian()"
                        class="cursor-pointer px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition flex items-center gap-1.5 shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        <i class="fa-solid fa-award text-xs" aria-hidden="true"></i>
                        <span>Terbitkan Sertifikat</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

<script>
    const perhatianStudentsData = @json($attentionList->values());
    let selectedPerhatianStudentId = perhatianStudentsData.length > 0 ? perhatianStudentsData[0].id : null;

    function selectPerhatianStudent(studentId) {
        const student = perhatianStudentsData.find(s => Number(s.id) === Number(studentId));
        if (!student) return;
        selectedPerhatianStudentId = student.id;

        document.querySelectorAll('.perhatian-student-item').forEach(el => {
            el.classList.remove('bg-amber-50/50', 'border-l-3', 'border-amber-500');
        });
        const activeBtn = document.getElementById(`perhatian-item-${student.id}`);
        if (activeBtn) {
            activeBtn.classList.add('bg-amber-50/50', 'border-l-3', 'border-amber-500');
        }

        const setText = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };

        setText('perhatianDetailName', student.name);
        setText('perhatianDetailSub', `${student.institution} · ${student.major}`);
        setText('perhatianDetailDivision', student.division);
        setText('perhatianDetailPeriod', `${student.start_date} s.d. ${student.end_date}`);
        setText('perhatianDetailPhone', student.phone || '-');
        setText('perhatianMonthsSummary', `${student.approved_count} dari ${student.total_months} bulan disetujui`);

        const badgeEl = document.getElementById('perhatianDetailBadge');
        if (badgeEl) {
            badgeEl.innerHTML = student.is_complete
                ? `<span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-800 border border-blue-200"><i class="fa-solid fa-circle-check text-[10px] mr-1" aria-hidden="true"></i>Siap Terbitkan Sertifikat</span>`
                : `<span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200"><i class="fa-solid fa-clock text-[10px] mr-1" aria-hidden="true"></i>Progres ${student.approved_count}/${student.total_months} Bulan</span>`;
        }

        // Render Progres Bulanan
        const monthsContainer = document.getElementById('perhatianMonthsContainer');
        if (monthsContainer) {
            monthsContainer.innerHTML = '';
            if (!student.months || student.months.length === 0) {
                monthsContainer.innerHTML = `<div class="p-6 text-center text-gray-500 text-xs">Periode magang siswa belum memiliki daftar bulan.</div>`;
            } else {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                const escapedName = String(student.name || '').replace(/'/g, "\\'");

                student.months.forEach(m => {
                    const row = document.createElement('div');
                    row.className = 'p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-gray-50/60 transition';

                    if (m.status !== 'unsubmitted') {
                        let statusBadgeHtml = '';
                        if (m.status === 'approved') {
                            statusBadgeHtml = `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border border-emerald-200 bg-emerald-50 text-emerald-700"><i class="fa-solid fa-circle-check text-[10px]" aria-hidden="true"></i> Disetujui (ACC)</span>`;
                        } else if (m.status === 'rejected') {
                            statusBadgeHtml = `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border border-rose-200 bg-rose-50 text-rose-700"><i class="fa-solid fa-triangle-exclamation text-[10px]" aria-hidden="true"></i> Perlu Perbaikan</span>`;
                        } else {
                            statusBadgeHtml = `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border border-amber-200 bg-amber-50 text-amber-800"><i class="fa-solid fa-clock text-[10px]" aria-hidden="true"></i> Menunggu Verifikasi</span>`;
                        }

                        let actionsHtml = '';
                        if (m.status !== 'approved') {
                            actionsHtml += `
                                <form method="POST" action="${m.approve_url}" class="inline-block m-0" onsubmit="return confirm('Setujui (ACC) berkas bulan ${m.month_name} milik ${escapedName}?');">
                                    <input type="hidden" name="_token" value="${csrfToken}">
                                    <button type="submit" class="cursor-pointer px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition flex items-center gap-1 shadow-xs">
                                        <i class="fa-solid fa-check text-[11px]" aria-hidden="true"></i>
                                        <span>ACC</span>
                                    </button>
                                </form>
                            `;
                        }
                        actionsHtml += `
                            <button type="button" onclick="openRejectProgresModal(${m.progress_id}, '${escapedName}', '${m.month_name}')"
                                class="cursor-pointer px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition flex items-center gap-1">
                                <i class="fa-solid fa-pen text-[10px]" aria-hidden="true"></i>
                                <span>Perbaiki</span>
                            </button>
                        `;

                        row.innerHTML = `
                            <div class="flex items-start gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-100 flex items-center justify-center shrink-0 text-sm mt-0.5" aria-hidden="true">
                                    <i class="fa-solid fa-file-pdf"></i>
                                </div>
                                <div class="min-w-0 space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <strong class="text-xs font-bold text-gray-900">${m.month_name}</strong>
                                        ${statusBadgeHtml}
                                    </div>
                                    <div>
                                        <a href="${m.download_url}" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-800 hover:text-blue-700 hover:underline">
                                            <span class="truncate max-w-[200px] sm:max-w-xs">${m.file_name}</span>
                                            <i class="fa-solid fa-arrow-up-right-from-square text-[10px] text-gray-400" aria-hidden="true"></i>
                                        </a>
                                    </div>
                                    <div class="text-[10px] text-gray-500">${m.file_size_formatted || ''} · Diunggah ${m.uploaded_at || '-'}</div>
                                    ${m.notes ? `<p class="text-[11px] text-gray-600 italic">Catatan siswa: "${m.notes}"</p>` : ''}
                                    ${m.feedback ? `<div class="p-2 bg-rose-50 border border-rose-100 rounded-lg text-rose-800 text-[11px]"><strong>Catatan revisi:</strong> ${m.feedback}</div>` : ''}
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 self-end sm:self-center shrink-0">${actionsHtml}</div>
                        `;
                    } else {
                        row.innerHTML = `
                            <div class="flex items-start gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-gray-100 text-gray-500 border border-gray-200 flex items-center justify-center shrink-0 text-sm mt-0.5" aria-hidden="true">
                                    <i class="fa-regular fa-clock"></i>
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <strong class="text-xs font-bold text-gray-800">${m.month_name}</strong>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600 border border-gray-200">
                                            Belum Dikumpulkan
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-gray-500">Peserta belum mengunggah berkas progres bulanan untuk periode ini.</p>
                                </div>
                            </div>
                            <div class="self-end sm:self-center shrink-0">
                                <span class="text-[11px] text-gray-500 italic">Menunggu unggahan</span>
                            </div>
                        `;
                    }
                    monthsContainer.appendChild(row);
                });
            }
        }

        // Pesan Apresiasi
        const msgForm = document.getElementById('perhatianFinalMessageForm');
        const msgInput = document.getElementById('perhatianInputFinalMessage');
        const msgStatus = document.getElementById('perhatianMsgStatus');
        if (msgForm) msgForm.action = student.save_message_url;
        if (msgInput) msgInput.value = student.final_message || '';
        if (msgStatus) {
            msgStatus.textContent = student.final_message
                ? 'Pesan apresiasi sudah tersimpan.'
                : 'Belum ada pesan apresiasi.';
        }

        // Sertifikat
        const certBadge = document.getElementById('perhatianCertBadge');
        const certStatusText = document.getElementById('perhatianCertStatusText');
        const certInfo = document.getElementById('perhatianCertInfo');
        const btnIssue = document.getElementById('btnPerhatianIssueCert');

        if (student.is_complete) {
            if (certBadge) certBadge.innerHTML = `<span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 text-[10px] font-bold border border-blue-200">Siap Diterbitkan</span>`;
            if (certStatusText) certStatusText.textContent = 'Seluruh berkas progres bulanan sudah disetujui.';
            if (certInfo) certInfo.textContent = 'Silakan klik Terbitkan Sertifikat dan masukkan nomor surat resmi.';
            if (btnIssue) {
                btnIssue.disabled = false;
                btnIssue.className = 'cursor-pointer px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition flex items-center gap-1.5 shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700';
                btnIssue.innerHTML = '<i class="fa-solid fa-award text-xs" aria-hidden="true"></i><span>Terbitkan Sertifikat</span>';
            }
        } else {
            if (certBadge) certBadge.innerHTML = `<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold border border-amber-200">Menunggu Progres</span>`;
            if (certStatusText) certStatusText.textContent = 'Sertifikat belum dapat diterbitkan.';
            if (certInfo) certInfo.textContent = `Baru ${student.approved_count} dari ${student.total_months} bulan berkas progres yang disetujui.`;
            if (btnIssue) {
                btnIssue.disabled = true;
                btnIssue.className = 'cursor-not-allowed px-4 py-2.5 rounded-xl bg-gray-100 text-gray-500 border border-gray-200 text-xs font-semibold flex items-center gap-1.5';
                btnIssue.innerHTML = '<i class="fa-solid fa-lock text-xs" aria-hidden="true"></i><span>Terkunci (Progres Belum Lengkap)</span>';
            }
        }
    }

    function issueCertFromPerhatian() {
        const student = perhatianStudentsData.find(s => Number(s.id) === Number(selectedPerhatianStudentId));
        if (!student) return;
        if (typeof openIssueCertModal === 'function') {
            openIssueCertModal(student);
        }
    }

    function filterPerhatianStudentList() {
        const q = (document.getElementById('searchPerhatianStudentInput')?.value || '').toLowerCase().trim();
        let visible = 0;
        document.querySelectorAll('.perhatian-student-item').forEach(item => {
            const name = item.getAttribute('data-name') || '';
            const inst = item.getAttribute('data-inst') || '';
            const match = name.includes(q) || inst.includes(q);
            item.style.display = match ? '' : 'none';
            if (match) visible++;
        });
        const badge = document.getElementById('perhatianCountBadge');
        if (badge) badge.textContent = `${visible} Peserta`;
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (selectedPerhatianStudentId !== null) {
            selectPerhatianStudent(selectedPerhatianStudentId);
        }
    });
</script>
