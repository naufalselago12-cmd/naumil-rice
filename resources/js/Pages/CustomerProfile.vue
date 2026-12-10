<template>
  <AppLayout>
    <div class="customer-profile-page py-4 py-md-5">
      <div class="container">
        <!-- Banner Hasil Klaim QR Point Struk -->
        <div v-if="claimBanner"
             :class="['alert d-flex align-items-start gap-3 rounded-4 shadow-sm mb-4 border-2', claimBanner.success ? 'alert-success border-success' : 'alert-warning border-warning']"
             role="status">
          <div class="fs-3 mt-1">
            <i :class="claimBanner.success ? 'fa-solid fa-gift text-success' : 'fa-solid fa-circle-info text-warning'"></i>
          </div>
          <div class="flex-grow-1">
            <div class="fw-bold fs-6 mb-1">
              {{ claimBanner.success ? 'Poin Berhasil Ditambahkan!' : 'Informasi Klaim Poin Struk' }}
            </div>
            <div class="small">{{ claimBanner.message }}</div>
          </div>
          <button type="button" class="btn-close" aria-label="Tutup" @click="claimBanner = null"></button>
        </div>

        <!-- ======================================================== -->
        <!-- SCENARIO A: CUSTOMER IS LOGGED IN & VERIFIED             -->
        <!-- ======================================================== -->
        <div v-if="isLoggedIn && customer" class="profile-dashboard">
          
          <!-- VIP Membership Card Header (Clean, Professional, Zero Duplication) -->
          <section class="membership-vip-card mb-4" aria-label="Profil Pelanggan Setia">
            <div class="vip-pattern-overlay" aria-hidden="true"></div>
            <div class="vip-card-content">
              <div class="vip-hero-layout">
                <div class="vip-identity">
                  <div class="vip-avatar" aria-hidden="true">
                    <img
                      v-if="customer.avatar"
                      :src="customer.avatar"
                      :alt="customer.name"
                      class="vip-avatar-img"
                      referrerpolicy="no-referrer"
                    />
                    <span v-else class="vip-avatar-initial">{{ customerInitial }}</span>
                  </div>

                  <div class="vip-identity-body">
                    <div class="vip-badge-row">
                      <span class="badge-vip">
                        <i class="fa-solid fa-crown" aria-hidden="true"></i>
                        <span>PELANGGAN SETIA</span>
                      </span>
                      <span class="badge-verified">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <span>Terverifikasi</span>
                      </span>
                    </div>

                    <h1 class="vip-name">{{ customer.name }}</h1>

                    <div class="vip-meta-list">
                      <span v-if="customer.email" class="vip-meta-item">
                        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                        <span>{{ customer.email }}</span>
                      </span>
                      <span v-if="customer.whatsapp && customer.whatsapp.trim()" class="vip-meta-item font-mono">
                        <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                        <span>{{ customer.whatsapp }}</span>
                      </span>
                      <button
                        v-else
                        type="button"
                        class="vip-meta-action"
                        @click="activeTab = 'profile'"
                      >
                        <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                        <span>Lengkapi No. WhatsApp</span>
                      </button>
                      <span v-if="customer.occupation && customer.occupation.trim()" class="vip-meta-item">
                        <i class="fa-solid fa-briefcase" aria-hidden="true"></i>
                        <span>{{ customer.occupation }}</span>
                      </span>
                    </div>
                  </div>
                </div>

                <div class="vip-actions-group">
                  <Link href="/" class="vip-btn-primary">
                    <i class="fa-solid fa-utensils" aria-hidden="true"></i>
                    <span>Pesan Menu Sekarang</span>
                  </Link>
                  <button type="button" class="vip-btn-ghost" @click="activeTab = 'profile'">
                    <i class="fa-solid fa-user-pen" aria-hidden="true"></i>
                    <span>Edit Profil</span>
                  </button>
                </div>
              </div>
            </div>
          </section>

          <!-- Quick Stats Row (Responsive Horizontal 4-Column KPI Grid on Desktop, 2x2 on Mobile) -->
          <section class="stats-kpi-grid mb-4" aria-label="Ringkasan Akun Pelanggan Setia">
            <div class="kpi-stat-card">
              <div class="kpi-icon-box kpi-icon-amber" aria-hidden="true">
                <i class="fa-solid fa-coins"></i>
              </div>
              <div class="kpi-body">
                <div class="kpi-value font-mono">{{ formatNumber(customer.loyalty_points || 0) }} <span class="kpi-unit">Pts</span></div>
                <div class="kpi-label">Saldo Poin Aktif</div>
              </div>
            </div>

            <div class="kpi-stat-card">
              <div class="kpi-icon-box kpi-icon-rose" aria-hidden="true">
                <i class="fa-solid fa-bag-shopping"></i>
              </div>
              <div class="kpi-body">
                <div class="kpi-value font-mono">{{ formatNumber(customer.orders?.length || 0) }}</div>
                <div class="kpi-label">Total Transaksi</div>
              </div>
            </div>

            <div class="kpi-stat-card">
              <div class="kpi-icon-box kpi-icon-emerald" aria-hidden="true">
                <i class="fa-solid fa-store"></i>
              </div>
              <div class="kpi-body">
                <div class="kpi-value font-mono">{{ formatNumber(customer.stores?.length || 0) }}</div>
                <div class="kpi-label">Cabang Langganan</div>
              </div>
            </div>

            <div class="kpi-stat-card">
              <div class="kpi-icon-box kpi-icon-violet" aria-hidden="true">
                <i class="fa-solid fa-gift"></i>
              </div>
              <div class="kpi-body">
                <div class="kpi-value font-mono">{{ formatNumber(totalEarnedPoints) }} <span class="kpi-unit">Pts</span></div>
                <div class="kpi-label">Total Poin Didapat</div>
              </div>
            </div>
          </section>

          <!-- Interactive Tabs -->
          <div class="bg-white rounded-4 shadow-sm border mb-4">
            <div class="nav-tabs-custom d-flex flex-wrap border-bottom p-2 gap-2">
              <button type="button" 
                      :class="['tab-btn', activeTab === 'points' ? 'active' : '']"
                      @click="activeTab = 'points'">
                <i class="fa-solid fa-coins text-warning me-2"></i> Mutasi & Histori Poin
              </button>
              <button type="button" 
                      :class="['tab-btn', activeTab === 'orders' ? 'active' : '']"
                      @click="activeTab = 'orders'">
                <i class="fa-solid fa-receipt text-primary me-2"></i> Histori Pesanan ({{ customer.orders?.length || 0 }})
              </button>
              <button type="button" 
                      :class="['tab-btn', activeTab === 'profile' ? 'active' : '']"
                      @click="activeTab = 'profile'">
                <i class="fa-solid fa-id-card text-success me-2"></i> Data Diri & Profil
              </button>
              <button type="button" 
                      :class="['tab-btn', activeTab === 'addresses' ? 'active' : '']"
                      @click="activeTab = 'addresses'">
                <i class="fa-solid fa-map-location-dot text-info me-2"></i> Buku Alamat ({{ customer.addresses?.length || 0 }})
              </button>
              <button type="button" 
                      :class="['tab-btn', activeTab === 'stores' ? 'active' : '']"
                      @click="activeTab = 'stores'">
                <i class="fa-solid fa-store text-danger me-2"></i> Toko Langganan
              </button>
            </div>

            <div class="p-4">
              <!-- ============================================== -->
              <!-- TAB 1: MUTASI & HISTORI CREDIT POINT          -->
              <!-- ============================================== -->
              <div v-if="activeTab === 'points'">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                  <div>
                    <h5 class="fw-bold mb-1"><i class="fa-solid fa-clock-rotate-left text-warning me-2"></i>Riwayat Transaksi Credit Point</h5>
                    <p class="text-muted small mb-0">Catatan perolehan dan pemakaian poin dari pesanan menu maupun promo eksklusif.</p>
                  </div>
                </div>

                <!-- Explanation info banner -->
                <div class="p-3 mb-4 rounded-3 bg-light border d-flex gap-3 align-items-start">
                  <div class="text-warning fs-3 mt-1"><i class="fa-solid fa-circle-question"></i></div>
                  <div class="small text-muted">
                    <strong class="text-dark d-block mb-1">Bagaimana Cara Mendapatkan Credit Point?</strong>
                    Poin reward dapat diperoleh secara otomatis ketika Anda memesan menu yang memiliki tanda poin reward di toko langganan. 
                    Anda juga dapat memilih opsi <em>"Dapatkan Poin Lebih Banyak"</em> pada promo tertentu untuk melipatgandakan poin pesanan Anda!
                  </div>
                </div>

                <!-- Transaction List Table -->
                <div v-if="customer.point_transactions && customer.point_transactions.length > 0" class="table-responsive">
                  <table class="table table-hover align-middle mb-0">
                    <thead class="table-light text-muted small">
                      <tr>
                        <th>TANGGAL & WAKTU</th>
                        <th>TIPE</th>
                        <th>CABANG TOKO</th>
                        <th>KETERANGAN</th>
                        <th class="text-end">JUMLAH POIN</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="tx in customer.point_transactions" :key="tx.id">
                        <td class="small font-mono text-muted">
                          {{ formatDate(tx.created_at) }}
                        </td>
                        <td>
                          <span v-if="tx.type === 'earn'" class="badge bg-success-subtle text-success border border-success">
                            <i class="fa-solid fa-arrow-down-left me-1"></i> Reward Menu
                          </span>
                          <span v-else-if="tx.type === 'bonus'" class="badge bg-warning-subtle text-dark border border-warning">
                            <i class="fa-solid fa-gift me-1"></i> Bonus Promo
                          </span>
                          <span v-else-if="tx.type === 'redeem'" class="badge bg-danger-subtle text-danger border border-danger">
                            <i class="fa-solid fa-arrow-up-right me-1"></i> Pemakaian
                          </span>
                          <span v-else class="badge bg-secondary-subtle text-dark border">
                            <i class="fa-solid fa-sliders me-1"></i> Penyesuaian
                          </span>
                        </td>
                        <td class="small fw-semibold">
                          {{ tx.store?.name || 'Seluruh Cabang' }}
                        </td>
                        <td class="small">
                          {{ tx.description }}
                          <span v-if="tx.order_id" class="text-muted font-mono d-block" style="font-size: 0.76rem;">
                            Ref Order #{{ tx.order?.order_number || tx.order_id }}
                          </span>
                        </td>
                        <td class="text-end font-mono fw-bold fs-6" :class="tx.points >= 0 ? 'text-success' : 'text-danger'">
                          {{ tx.points >= 0 ? '+' : '' }}{{ formatNumber(tx.points) }} Pts
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- Empty state -->
                <div v-else class="text-center py-5">
                  <div class="empty-icon text-muted mb-2">
                    <i class="fa-solid fa-coins fa-3x"></i>
                  </div>
                  <h6 class="fw-bold">Belum Ada Transaksi Poin</h6>
                  <p class="text-muted small mb-3">Pesan menu makanan favorit Anda untuk mulai mengumpulkan Credit Point!</p>
                  <Link href="/" class="btn btn-warning btn-sm fw-bold">
                    <i class="fa-solid fa-store me-1"></i> Pesan Sekarang
                  </Link>
                </div>
              </div>

              <!-- ============================================== -->
              <!-- TAB 2: HISTORI PESANAN (PURCHASE HISTORY)      -->
              <!-- ============================================== -->
              <div v-if="activeTab === 'orders'">
                <div class="d-flex justify-content-between align-items-center mb-3">
                  <div>
                    <h5 class="fw-bold mb-1"><i class="fa-solid fa-receipt text-primary me-2"></i>Histori Pembelian Makanan</h5>
                    <p class="text-muted small mb-0">Daftar semua pesanan yang pernah Anda lakukan di seluruh cabang Naumil Store.</p>
                  </div>
                </div>

                <div v-if="customer.orders && customer.orders.length > 0" class="d-flex flex-column gap-3">
                  <div v-for="order in customer.orders" :key="order.id" class="order-history-card p-3 rounded-4 border bg-light shadow-sm">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2 pb-2 border-bottom">
                      <div>
                        <div class="d-flex align-items-center gap-2">
                          <span class="fw-bold font-mono text-primary fs-6">{{ order.order_number }}</span>
                          <span :class="['badge rounded-pill', getStatusBadgeClass(order.status)]">
                            {{ order.status }}
                          </span>
                        </div>
                        <small class="text-muted d-block mt-1">
                          <i class="fa-solid fa-calendar me-1"></i> {{ formatDate(order.created_at) }} &bull;
                          <i class="fa-solid fa-store ms-1 me-1"></i> <strong>{{ order.store?.name || 'Cabang' }}</strong>
                        </small>
                      </div>

                      <div class="text-end">
                        <span class="small text-muted d-block">Total Pembayaran:</span>
                        <strong class="fs-5 font-mono text-dark">Rp {{ formatNumber(order.total_amount) }}</strong>
                      </div>
                    </div>

                    <!-- Items List -->
                    <div class="order-items-list mb-3">
                      <div v-for="item in order.items" :key="item.id" class="d-flex justify-content-between py-1 small border-bottom border-dashed">
                        <div>
                          <strong>{{ item.menu_name || item.menu?.name }}</strong>
                          <span class="text-muted ms-1">x{{ item.quantity }}</span>
                          <span v-if="item.selected_options && item.selected_options.length" class="text-muted d-block" style="font-size: 0.78rem;">
                            + {{ formatOptions(item.selected_options) }}
                          </span>
                        </div>
                        <span class="font-mono text-muted">Rp {{ formatNumber(item.subtotal) }}</span>
                      </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-1">
                      <div>
                        <span v-if="order.points_earned > 0" class="badge bg-warning-subtle text-dark border border-warning">
                          <i class="fa-solid fa-coins text-warning me-1"></i> Reward Poin: +{{ order.points_earned }} Pts
                        </span>
                        <span v-else class="text-muted small">
                          Metode Bayar: <strong>{{ order.payment_method }}</strong>
                        </span>
                      </div>

                      <div class="d-flex align-items-center gap-2">
                        <Link :href="'/trace/' + order.order_number" class="btn btn-sm btn-outline-primary">
                          <i class="fa-solid fa-location-crosshairs me-1"></i> Lacak Status Pesanan
                        </Link>
                        <Link v-if="order.status !== 'Order Reject' && order.status !== 'Order Ready' && order.status !== 'Order On Delivery'" 
                              :href="'/trace/' + order.order_number + '?action=cancel'" 
                              class="btn btn-sm btn-outline-danger">
                          <i class="fa-solid fa-ban me-1"></i> Batalkan
                        </Link>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Empty state -->
                <div v-else class="text-center py-5">
                  <div class="empty-icon text-muted mb-2">
                    <i class="fa-solid fa-utensils fa-3x"></i>
                  </div>
                  <h6 class="fw-bold">Belum Ada Riwayat Pesanan</h6>
                  <p class="text-muted small mb-3">Anda belum memiliki pesanan makanan. Kunjungi cabang favorit Anda untuk mulai memesan!</p>
                  <Link href="/" class="btn btn-primary btn-sm fw-bold">
                    <i class="fa-solid fa-store me-1"></i> Jelajahi Menu Toko
                  </Link>
                </div>
              </div>

              <!-- ============================================== -->
              <!-- TAB 3: DATA DIRI & PROFIL PELANGGAN SETIA       -->
              <!-- ============================================== -->
              <div v-if="activeTab === 'profile'">
                <h5 class="fw-bold mb-1"><i class="fa-solid fa-id-card text-success me-2"></i>Informasi Akun & Data Diri</h5>
                <p class="text-muted small mb-4">Pastikan data kontak dan alamat pengiriman selalu akurat agar proses pesanan lancar.</p>

                <div v-if="profileUpdateSuccess" class="alert alert-success d-flex align-items-center gap-2 mb-4 py-2">
                  <i class="fa-solid fa-circle-check"></i>
                  <span>{{ profileUpdateSuccess }}</span>
                </div>

                <form @submit.prevent="submitProfileUpdate">
                  <div class="form-row-2 mb-3">
                    <div class="input-group-modern">
                      <label class="modern-label">
                        <span>Nama Lengkap <strong class="text-danger">*</strong></span>
                      </label>
                      <div class="modern-field-wrapper">
                        <i class="fa-solid fa-user field-icon"></i>
                        <input type="text" v-model="profileForm.name" class="modern-input" required />
                      </div>
                    </div>

                    <div class="input-group-modern">
                      <label class="modern-label">
                        <span>Jenis Kelamin <strong class="text-danger">*</strong></span>
                      </label>
                      <div class="gender-pill-group">
                        <label :class="['gender-pill', profileForm.gender === 'Laki-laki' ? 'active' : '']">
                          <input type="radio" value="Laki-laki" v-model="profileForm.gender" class="d-none" />
                          <i class="fa-solid fa-mars"></i>
                          <span>Laki-laki</span>
                        </label>
                        <label :class="['gender-pill', profileForm.gender === 'Perempuan' ? 'active' : '']">
                          <input type="radio" value="Perempuan" v-model="profileForm.gender" class="d-none" />
                          <i class="fa-solid fa-venus"></i>
                          <span>Perempuan</span>
                        </label>
                      </div>
                    </div>
                  </div>

                  <div class="form-row-2 mb-3">
                    <div class="input-group-modern">
                      <label class="modern-label">
                        <span>Email Valid (Terdaftar)</span>
                      </label>
                      <div class="modern-field-wrapper">
                        <i class="fa-solid fa-envelope field-icon"></i>
                        <input type="email" :value="customer.email" class="modern-input is-disabled" disabled />
                        <span class="verified-badge-pill">
                          <i class="fa-solid fa-circle-check text-success me-1"></i> Terverifikasi
                        </span>
                      </div>
                      <small class="text-muted d-block mt-1" style="font-size: 0.76rem;">Email utama tidak dapat diubah untuk keamanan poin.</small>
                    </div>

                    <div class="input-group-modern">
                      <label class="modern-label">
                        <span>Nomor HP / WhatsApp <strong class="text-danger">*</strong></span>
                      </label>
                      <div class="modern-field-wrapper">
                        <i class="fa-brands fa-whatsapp field-icon text-success"></i>
                        <input type="text" v-model="profileForm.whatsapp" class="modern-input font-mono" required />
                      </div>
                    </div>
                  </div>

                  <div class="form-row-2 mb-3">
                    <div class="input-group-modern">
                      <label class="modern-label">
                        <span>Pekerjaan Saat Ini <strong class="text-danger">*</strong></span>
                      </label>
                      <div class="modern-field-wrapper">
                        <i class="fa-solid fa-briefcase field-icon"></i>
                        <input type="text" v-model="profileForm.occupation" class="modern-input" placeholder="Contoh: Karyawan Swasta, Pengusaha..." required />
                      </div>
                    </div>

                    <div class="input-group-modern">
                      <label class="modern-label">
                        <span>Alamat Pengiriman Lengkap <strong class="text-danger">*</strong></span>
                      </label>
                      <div class="modern-field-wrapper textarea-wrapper">
                        <i class="fa-solid fa-map-location-dot field-icon textarea-icon"></i>
                        <textarea v-model="profileForm.address" rows="2" class="modern-input modern-textarea" placeholder="Nama Jalan, No. Rumah, RT/RW, Patokan..." required></textarea>
                      </div>
                    </div>
                  </div>

                  <div class="text-end pt-3 border-top">
                    <button type="submit" class="btn btn-primary px-4 fw-bold" :disabled="savingProfile">
                      <i v-if="savingProfile" class="fa-solid fa-spinner fa-spin me-1"></i>
                      <i v-else class="fa-solid fa-floppy-disk me-1"></i>
                      <span>{{ savingProfile ? 'Menyimpan...' : 'Simpan Perubahan Profil' }}</span>
                    </button>
                  </div>
                </form>
              </div>

              <!-- ============================================== -->
              <!-- TAB 4: BUKU ALAMAT PENGIRIMAN (MULTI-ALAMAT)   -->
              <!-- ============================================== -->
              <div v-if="activeTab === 'addresses'">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                  <div>
                    <h5 class="fw-bold mb-1"><i class="fa-solid fa-map-location-dot text-info me-2"></i>Buku Alamat Pengiriman</h5>
                    <p class="text-muted small mb-0">Simpan alamat rumah/kantor cukup 1 kali. Anda bisa menambahkan alamat baru kapan saja saat ingin kirim ke lokasi berbeda.</p>
                  </div>
                  <button v-if="!showAddressForm" type="button" class="btn btn-primary btn-sm fw-bold" @click="openNewAddressForm">
                    <i class="fa-solid fa-plus me-1"></i> Tambah Alamat Baru
                  </button>
                </div>

                <!-- Form Tambah / Edit Alamat -->
                <div v-if="showAddressForm" class="p-3 p-md-4 border rounded-4 bg-light mb-4 shadow-sm">
                  <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-dark">
                      {{ editingAddressId ? 'Edit Alamat Tersimpan' : 'Tambah Alamat Pengiriman Baru' }}
                    </h6>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="cancelAddressForm">Batal</button>
                  </div>

                  <form @submit.prevent="submitAddressForm">
                    <div class="cp-addr-top-grid">
                      <div class="cp-field">
                        <label for="cp-addr-label" class="form-label small fw-bold mb-1">Label Alamat <span class="text-danger">*</span></label>
                        <input id="cp-addr-label" v-model="addressForm.label" type="text" class="cp-input" maxlength="50" placeholder="Rumah / Kantor / Orang Tua" required />
                      </div>
                      <div class="cp-field">
                        <label for="cp-addr-recipient" class="form-label small fw-bold mb-1">Nama Penerima</label>
                        <input id="cp-addr-recipient" v-model="addressForm.recipient_name" type="text" class="cp-input" placeholder="Nama penerima" />
                      </div>
                      <div class="cp-field">
                        <label for="cp-addr-phone" class="form-label small fw-bold mb-1">No. HP / WhatsApp</label>
                        <input id="cp-addr-phone" v-model="addressForm.phone" type="text" class="cp-input font-mono" placeholder="0812..." />
                      </div>
                    </div>

                    <KiriminAjaRegionForm v-model="addressForm" map-height="240px" />

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
                      <label class="d-flex align-items-center gap-2 small cursor-pointer">
                        <input v-model="addressForm.is_default" type="checkbox" class="form-check-input mt-0" />
                        <span class="fw-semibold">Jadikan Alamat Utama</span>
                      </label>
                      <button type="submit" class="btn btn-primary fw-bold px-4" :disabled="savingAddress">
                        <i v-if="savingAddress" class="fa-solid fa-spinner fa-spin me-1"></i>
                        <i v-else class="fa-solid fa-floppy-disk me-1"></i>
                        {{ savingAddress ? 'Menyimpan...' : 'Simpan Alamat' }}
                      </button>
                    </div>
                  </form>
                </div>

                <!-- Daftar Alamat Tersimpan -->
                <div v-if="customer.addresses && customer.addresses.length > 0" class="cp-cards-grid-2">
                  <div v-for="addr in customer.addresses" :key="addr.id" class="cp-grid-card-wrap">
                    <div class="p-3 rounded-4 border h-100 d-flex flex-column justify-content-between"
                         :class="addr.is_default ? 'border-success bg-success-subtle' : 'bg-white shadow-sm'">
                      <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <span class="fw-bold text-dark fs-6">{{ addr.label }}</span>
                          <span v-if="addr.is_default" class="badge bg-success">Alamat Utama</span>
                        </div>
                        <div class="small fw-semibold text-dark">{{ addr.recipient_name || customer.name }} · <span class="font-mono">{{ addr.phone || customer.whatsapp }}</span></div>
                        <div class="small text-muted mt-1">{{ addr.full_address }}</div>
                        <div v-if="addr.address_note" class="small text-primary mt-1">
                          <i class="fa-solid fa-signs-post me-1"></i> Patokan/Gang: {{ addr.address_note }}
                        </div>
                        <div class="small text-muted font-mono mt-1" style="font-size: 0.75rem;">
                          Pin: {{ Number(addr.latitude).toFixed(5) }}, {{ Number(addr.longitude).toFixed(5) }}
                        </div>
                      </div>
                      <div class="d-flex flex-wrap gap-2 mt-3 pt-2 border-top">
                        <button v-if="!addr.is_default" type="button" class="btn btn-sm btn-outline-success" @click="setDefaultAddress(addr.id)">
                          Jadikan Utama
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="editSavedAddress(addr)">
                          <i class="fa-solid fa-pen"></i> Edit
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger ms-auto" @click="deleteSavedAddress(addr.id)">
                          <i class="fa-solid fa-trash"></i>
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
                <div v-else-if="!showAddressForm" class="text-center py-5 border rounded-4 bg-light">
                  <i class="fa-solid fa-map-pin fa-2x text-muted mb-2"></i>
                  <h6 class="fw-bold text-dark">Belum Ada Alamat Pengiriman Tersimpan</h6>
                  <p class="text-muted small mb-3">Tambahkan alamat rumah atau kantor Anda 1 kali saja untuk mempercepat checkout pengiriman.</p>
                  <button type="button" class="btn btn-primary btn-sm fw-bold" @click="openNewAddressForm">
                    <i class="fa-solid fa-plus me-1"></i> Tambah Alamat Pertama
                  </button>
                </div>
              </div>

              <!-- ============================================== -->
              <!-- TAB 4: CABANG TOKO LANGGANAN                  -->
              <!-- ============================================== -->
              <div v-if="activeTab === 'stores'">
                <div class="d-flex justify-content-between align-items-center mb-3">
                  <div>
                    <h5 class="fw-bold mb-1"><i class="fa-solid fa-store text-danger me-2"></i>Pilihan Cabang Toko Langganan</h5>
                    <p class="text-muted small mb-0">Pilih cabang mana saja yang ingin Anda jadikan toko langganan. Anda dapat memilih lebih dari satu cabang.</p>
                  </div>
                </div>

                <div v-if="storeUpdateSuccess" class="alert alert-success d-flex align-items-center gap-2 mb-3 py-2">
                  <i class="fa-solid fa-circle-check"></i>
                  <span>{{ storeUpdateSuccess }}</span>
                </div>

                <div class="cp-cards-grid-2 mb-4">
                  <div v-for="st in allStores" :key="st.id" class="cp-grid-card-wrap">
                    <label :class="['store-choice-card p-3 rounded-4 border d-flex gap-3 align-items-start cursor-pointer h-100', selectedStoreIds.includes(st.id) ? 'selected border-primary bg-primary-subtle' : 'bg-light']">
                      <input type="checkbox" :value="st.id" v-model="selectedStoreIds" class="form-check-input mt-1" />
                      <div class="flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                          <strong class="fs-6">{{ st.name }}</strong>
                          <span class="badge bg-secondary-subtle text-dark font-mono">{{ st.code }}</span>
                        </div>
                        <p class="small text-muted mb-2">{{ st.address }}</p>
                        <div class="d-flex gap-2">
                          <Link :href="'/' + (st.slug || st.code)" class="btn btn-sm btn-outline-secondary py-0" style="font-size: 0.78rem;">
                            <i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Buka Menu Cabang
                          </Link>
                        </div>
                      </div>
                    </label>
                  </div>
                </div>

                <div class="text-end pt-3 border-top">
                  <button type="button" class="btn btn-danger px-4 fw-bold" @click="submitStoresUpdate" :disabled="savingStores">
                    <i v-if="savingStores" class="fa-solid fa-spinner fa-spin me-1"></i>
                    <i v-else class="fa-solid fa-check-double me-1"></i>
                    <span>{{ savingStores ? 'Memperbarui...' : 'Simpan Pilihan Toko Langganan' }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- ======================================================== -->
        <!-- SCENARIO B: GUEST / NOT LOGGED IN YET                    -->
        <!-- ======================================================== -->
        <div v-else class="loyalty-guest-portal max-w-800 mx-auto">
          <!-- Hero Section -->
          <div class="text-center mb-4">
            <div class="guest-crown-bubble mb-3 mx-auto">
              <i class="fa-solid fa-crown text-warning fa-2x"></i>
            </div>
            <h2 class="fw-bold mb-2">Portal Pelanggan Setia Naumil Store</h2>
            <p class="text-muted">
              Daftar sebagai Pelanggan Setia untuk kumpulkan <strong>Credit Points</strong> di setiap pembelian menu, nikmati <strong>diskon khusus</strong>, dan promo eksklusif cabang langganan Anda!
            </p>
          </div>

          <!-- Benefits Highlight: 1 row on Desktop (3 columns side by side), stacked on mobile -->
          <div class="benefits-grid mb-4">
            <div class="benefit-card">
              <div class="benefit-icon-bubble bg-amber-soft text-amber">
                <i class="fa-solid fa-coins fa-xl"></i>
              </div>
              <div class="benefit-body">
                <h6 class="benefit-title">Credit Point</h6>
                <p class="benefit-desc">Kumpulkan poin di setiap porsi menu untuk ditukar potongan harga.</p>
              </div>
            </div>
            <div class="benefit-card">
              <div class="benefit-icon-bubble bg-rose-soft text-rose">
                <i class="fa-solid fa-percent fa-xl"></i>
              </div>
              <div class="benefit-body">
                <h6 class="benefit-title">Promo Eksklusif</h6>
                <p class="benefit-desc">Diskon presentase all-menu atau potongan belanja spesial member.</p>
              </div>
            </div>
            <div class="benefit-card">
              <div class="benefit-icon-bubble bg-blue-soft text-blue">
                <i class="fa-solid fa-store fa-xl"></i>
              </div>
              <div class="benefit-body">
                <h6 class="benefit-title">Multi Cabang Toko</h6>
                <p class="benefit-desc">Pilih dan ikuti lebih dari satu cabang toko favorit Anda.</p>
              </div>
            </div>
          </div>

          <!-- Banner Klaim QR Point untuk Pengunjung Belum Login -->
          <div v-if="pendingClaimInfo && pendingClaimInfo.can_claim"
               class="p-3 p-md-4 mb-4 rounded-4 border border-2 border-success bg-success-subtle text-success-emphasis shadow-sm">
            <div class="d-flex align-items-start gap-3">
              <div class="fs-2 text-success"><i class="fa-solid fa-qrcode"></i></div>
              <div>
                <div class="fw-bold fs-6 mb-1">
                  Ayo Jadi Pelanggan Setia &amp; Klaim +{{ pendingClaimInfo.claimable_points }} Poin!
                </div>
                <div class="small">
                  Struk pesanan <strong>#{{ pendingClaimInfo.order_number }}</strong> ({{ pendingClaimInfo.store_name }}) siap memberikan
                  <strong>+{{ pendingClaimInfo.claimable_points }} Credit Point</strong>.
                  Silakan <strong>Masuk</strong> jika sudah punya akun, atau <strong>Daftar Pelanggan Baru</strong> di bawah — poin akan langsung otomatis bertambah!
                </div>
              </div>
            </div>
          </div>

          <!-- Auth Box Card -->
          <div class="auth-card-modern shadow-sm">
            <!-- Modern Segmented Tabs: Login vs Register (disembunyikan saat mode Lupa Password / OTP Google) -->
            <div v-if="authTab !== 'forgot' && authTab !== 'google_otp'" class="auth-segmented-tabs mb-4">
              <button type="button" 
                      :class="['segmented-tab-btn', authTab === 'login' ? 'active' : '']"
                      @click="authTab = 'login'">
                <i class="fa-solid fa-right-to-bracket me-2"></i> Masuk Akun
              </button>
              <button type="button" 
                      :class="['segmented-tab-btn', authTab === 'register' ? 'active' : '']"
                      @click="authTab = 'register'">
                <i class="fa-solid fa-user-plus me-2"></i> Daftar Pelanggan Baru
              </button>
            </div>

            <!-- SUB-VIEW 1: LOGIN -->
            <div v-if="authTab === 'login'">
              <div v-if="loginSuccessMsg" class="modern-alert alert-success-modern mb-4" role="status" aria-live="polite">
                <i class="fa-solid fa-circle-check alert-icon"></i>
                <div class="alert-text">{{ loginSuccessMsg }}</div>
              </div>

              <div v-if="loginError" class="modern-alert alert-error mb-4" role="alert" aria-live="assertive">
                <i class="fa-solid fa-triangle-exclamation alert-icon"></i>
                <div class="alert-text">{{ loginError }}</div>
              </div>

              <form method="POST" @submit.prevent="submitLogin">
                <div class="input-group-modern mb-3">
                  <label for="login-email" class="modern-label">
                    <span>Email Terdaftar <strong class="text-danger" aria-hidden="true">*</strong></span>
                  </label>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-envelope field-icon" aria-hidden="true"></i>
                    <input id="login-email"
                           name="email"
                           type="email"
                           v-model="loginForm.email"
                           class="modern-input"
                           autocomplete="username"
                           spellcheck="false"
                           enterkeyhint="next"
                           placeholder="contoh: naufal@gmail.com"
                           required />
                  </div>
                </div>

                <div class="input-group-modern mb-4">
                  <div class="modern-label">
                    <label for="login-password" class="mb-0">
                      <span>Password Login <strong class="text-danger" aria-hidden="true">*</strong></span>
                    </label>
                    <button type="button" class="forgot-link-btn" @click="openForgotPassword">
                      Lupa Password?
                    </button>
                  </div>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-lock field-icon" aria-hidden="true"></i>
                    <input id="login-password"
                           name="password"
                           :type="showPassword ? 'text' : 'password'"
                           v-model="loginForm.password"
                           class="modern-input has-toggle"
                           autocomplete="current-password"
                           enterkeyhint="done"
                           placeholder="Masukkan password Anda"
                           required />
                    <button type="button"
                            class="field-toggle-btn"
                            :aria-pressed="showPassword ? 'true' : 'false'"
                            :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                            @click="showPassword = !showPassword">
                      <i :class="['fa-solid', showPassword ? 'fa-eye-slash' : 'fa-eye']" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>

                <button type="submit" class="btn-modern-submit" :disabled="loggingIn">
                  <i v-if="loggingIn" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                  <i v-else class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                  <span>{{ loggingIn ? 'Memverifikasi Akun...' : 'Masuk ke Akun Pelanggan Setia' }}</span>
                </button>
              </form>

              <GoogleLoginButton
                label="Masuk dengan Google"
                return-to="/customer/profile"
              />

              <!-- Resend activation helper -->
              <div v-if="showResendActivation" class="mt-4 p-3 bg-light rounded-4 border text-center">
                <small class="text-muted d-block mb-2">Belum menerima email aktivasi verifikasi akun?</small>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="handleResendActivation" :disabled="resendingActivation">
                  <i v-if="resendingActivation" class="fa-solid fa-spinner fa-spin me-1"></i>
                  <i v-else class="fa-solid fa-envelope me-1"></i>
                  <span>Kirim Ulang Link Aktivasi</span>
                </button>
              </div>
            </div>

            <!-- SUB-VIEW 1A: GOOGLE OAUTH MANDATORY OTP VERIFICATION -->
            <div v-else-if="authTab === 'google_otp'" class="google-otp-flow">
              <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <button type="button" class="btn-back-login" @click="cancelGoogleOtp" :disabled="googleOtpCancelling">
                  <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                  <span>Ganti Akun / Batal</span>
                </button>
                <span class="forgot-step-pill">Verifikasi Keamanan</span>
              </div>

              <div class="text-center mb-3">
                <div class="forgot-icon-bubble mx-auto mb-2" aria-hidden="true">
                  <i class="fa-solid fa-shield-halved fa-lg"></i>
                </div>
                <h3 id="google-otp-heading" ref="googleOtpHeadingRef" tabindex="-1" class="fw-bold fs-4 mb-1 text-dark forgot-heading-focus">
                  Verifikasi OTP Akun Google
                </h3>
                <p class="text-muted small mb-0">
                  Autentikasi Google berhasil! Masukkan 6 digit kode OTP yang dikirim ke email Google Anda untuk menyelesaikan proses masuk.
                </p>
              </div>

              <!-- Connected Google Account Chip -->
              <div v-if="googleOtpState" class="forgot-email-chip mb-3">
                <div class="d-flex align-items-center gap-2" style="min-inline-size: 0;">
                  <img
                    v-if="googleOtpState.avatar"
                    :src="googleOtpState.avatar"
                    :alt="googleOtpState.name"
                    class="google-otp-avatar"
                    referrerpolicy="no-referrer"
                  />
                  <div v-else class="google-otp-avatar-fallback" aria-hidden="true">
                    <i class="fa-brands fa-google"></i>
                  </div>
                  <div style="min-inline-size: 0;">
                    <div class="fw-bold text-dark small" style="overflow-wrap: break-word;">{{ googleOtpState.name }}</div>
                    <small class="text-muted d-block" style="overflow-wrap: anywhere;">{{ googleOtpState.email }}</small>
                  </div>
                </div>
                <span class="badge bg-success-subtle text-success border border-success" style="flex-shrink: 0;">
                  <i class="fa-brands fa-google me-1"></i> Terhubung
                </span>
              </div>

              <div v-if="googleOtpError" class="modern-alert alert-error mb-3" role="alert" aria-live="assertive">
                <i class="fa-solid fa-triangle-exclamation alert-icon" aria-hidden="true"></i>
                <div class="alert-text">{{ googleOtpError }}</div>
              </div>
              <div v-if="googleOtpInfo" class="modern-alert alert-info-modern mb-3" role="status" aria-live="polite">
                <i class="fa-solid fa-envelope-circle-check alert-icon" aria-hidden="true"></i>
                <div class="alert-text">{{ googleOtpInfo }}</div>
              </div>

              <form method="POST" @submit.prevent="submitGoogleVerifyOtp" aria-labelledby="google-otp-heading">
                <div class="input-group-modern mb-4">
                  <label for="google-otp-input" class="modern-label">
                    <span>Kode OTP Verifikasi (6 Digit Angka) <strong class="text-danger" aria-hidden="true">*</strong></span>
                  </label>
                  <span id="google-otp-hint" class="field-hint-above">
                    Periksa kotak masuk atau folder Spam email <strong>{{ googleOtpState?.email }}</strong>. Berlaku selama 10 menit.
                  </span>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-key field-icon" aria-hidden="true"></i>
                    <input id="google-otp-input"
                           ref="googleOtpInputRef"
                           name="otp"
                           type="text"
                           inputmode="numeric"
                           autocomplete="one-time-code"
                           autocorrect="off"
                           autocapitalize="none"
                           spellcheck="false"
                           pattern="\d{6}"
                           maxlength="6"
                           enterkeyhint="done"
                           :value="googleOtpCode"
                           @input="handleGoogleOtpInput"
                           class="modern-input modern-input-accessible otp-single-input"
                           aria-describedby="google-otp-hint"
                           :aria-invalid="googleOtpError ? 'true' : 'false'"
                           placeholder="000000"
                           required />
                  </div>
                </div>

                <button type="submit" class="btn-modern-submit mb-3" :disabled="googleOtpVerifying">
                  <i v-if="googleOtpVerifying" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                  <i v-else class="fa-solid fa-shield-check" aria-hidden="true"></i>
                  <span>{{ googleOtpVerifying ? 'Memverifikasi OTP...' : 'Verifikasi OTP & Masuk' }}</span>
                </button>

                <div class="text-center">
                  <span class="small text-muted d-block mb-2">Belum menerima email kode OTP?</span>
                  <button type="button"
                          class="btn-resend-link"
                          :disabled="googleOtpResending || googleOtpCooldown > 0"
                          @click="resendGoogleOtp">
                    <i v-if="googleOtpResending" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                    <i v-else class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                    <span v-if="googleOtpCooldown > 0">Kirim Ulang OTP ({{ googleOtpCooldown }}d)</span>
                    <span v-else>Kirim Ulang Kode OTP</span>
                  </button>
                </div>
              </form>
            </div>

            <!-- SUB-VIEW 1B: FORGOT PASSWORD (EMAIL -> OTP -> RESET PASSWORD) -->
            <div v-else-if="authTab === 'forgot'" class="forgot-password-flow">
              <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <button type="button" class="btn-back-login" @click="closeForgotPassword">
                  <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                  <span>Kembali ke Login</span>
                </button>
                <span class="forgot-step-pill" v-if="forgotStep <= 3">Langkah {{ forgotStep }} dari 3</span>
              </div>

              <div class="text-center mb-3">
                <div class="forgot-icon-bubble mx-auto mb-2" aria-hidden="true">
                  <i :class="[
                    'fa-solid fa-lg',
                    forgotStep === 1 ? 'fa-key' :
                    forgotStep === 2 ? 'fa-shield-halved' :
                    forgotStep === 3 ? 'fa-lock-open' : 'fa-circle-check'
                  ]"></i>
                </div>
                <h3 id="forgot-heading" ref="forgotHeadingRef" tabindex="-1" class="fw-bold fs-4 mb-1 text-dark forgot-heading-focus">
                  {{
                    forgotStep === 1 ? 'Lupa Password Akun' :
                    forgotStep === 2 ? 'Verifikasi Kode OTP' :
                    forgotStep === 3 ? 'Buat Password Baru' :
                    'Password Berhasil Diperbarui!'
                  }}
                </h3>
                <p class="text-muted small mb-0">
                  {{
                    forgotStep === 1 ? 'Masukkan email Pelanggan Setia yang terdaftar untuk menerima kode OTP 6 digit.' :
                    forgotStep === 2 ? 'Masukkan 6 digit kode OTP yang telah kami kirim ke email Anda.' :
                    forgotStep === 3 ? 'Kode OTP terverifikasi. Silakan buat password baru dan konfirmasi password Anda.' :
                    'Akun Pelanggan Setia Anda sudah siap digunakan dengan password baru.'
                  }}
                </p>
              </div>

              <!-- Progress Tracker -->
              <nav v-if="forgotStep <= 3" aria-label="Tahapan reset password" class="mb-4">
                <ol class="forgot-stepper">
                  <li :class="['stepper-item', forgotStep === 1 ? 'is-active' : (forgotStep > 1 ? 'is-done' : '')]"
                      :aria-current="forgotStep === 1 ? 'step' : undefined">
                    <span class="stepper-num" aria-hidden="true">
                      <i v-if="forgotStep > 1" class="fa-solid fa-check"></i>
                      <span v-else>1</span>
                    </span>
                    <span class="stepper-label">Email</span>
                  </li>
                  <li :class="['stepper-item', forgotStep === 2 ? 'is-active' : (forgotStep > 2 ? 'is-done' : '')]"
                      :aria-current="forgotStep === 2 ? 'step' : undefined">
                    <span class="stepper-num" aria-hidden="true">
                      <i v-if="forgotStep > 2" class="fa-solid fa-check"></i>
                      <span v-else>2</span>
                    </span>
                    <span class="stepper-label">Kode OTP</span>
                  </li>
                  <li :class="['stepper-item', forgotStep === 3 ? 'is-active' : '']"
                      :aria-current="forgotStep === 3 ? 'step' : undefined">
                    <span class="stepper-num" aria-hidden="true">3</span>
                    <span class="stepper-label">Reset Password</span>
                  </li>
                </ol>
              </nav>

              <!-- Alert Banner -->
              <div v-if="forgotError" class="modern-alert alert-error mb-3" role="alert" aria-live="assertive">
                <i class="fa-solid fa-triangle-exclamation alert-icon" aria-hidden="true"></i>
                <div class="alert-text">{{ forgotError }}</div>
              </div>
              <div v-if="forgotInfo && forgotStep < 4" class="modern-alert alert-info-modern mb-3" role="status" aria-live="polite">
                <i class="fa-solid fa-envelope-circle-check alert-icon" aria-hidden="true"></i>
                <div class="alert-text">{{ forgotInfo }}</div>
              </div>

              <!-- STEP 1: INPUT EMAIL & KIRIM OTP -->
              <form v-if="forgotStep === 1" method="POST" @submit.prevent="submitForgotSendOtp" aria-labelledby="forgot-heading">
                <div class="input-group-modern mb-4">
                  <label for="forgot-email" class="modern-label">
                    <span>Email Pelanggan Setia <strong class="text-danger" aria-hidden="true">*</strong></span>
                  </label>
                  <span id="forgot-email-hint" class="field-hint-above">
                    Format: nama@email.com (sesuai email saat mendaftar Pelanggan Setia).
                  </span>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-envelope field-icon" aria-hidden="true"></i>
                    <input id="forgot-email"
                           ref="forgotEmailInputRef"
                           name="email"
                           type="email"
                           v-model="forgotForm.email"
                           class="modern-input modern-input-accessible"
                           autocomplete="username"
                           spellcheck="false"
                           enterkeyhint="next"
                           aria-describedby="forgot-email-hint"
                           :aria-invalid="forgotError ? 'true' : 'false'"
                           placeholder="contoh: naufal@gmail.com"
                           required />
                  </div>
                </div>

                <button type="submit" class="btn-modern-submit" :disabled="forgotSendingOtp">
                  <i v-if="forgotSendingOtp" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                  <i v-else class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                  <span>{{ forgotSendingOtp ? 'Mengirim Kode OTP...' : 'Kirim Kode OTP ke Email' }}</span>
                </button>
              </form>

              <!-- STEP 2: MASUKKAN KODE OTP 6 DIGIT -->
              <form v-else-if="forgotStep === 2" method="POST" @submit.prevent="submitForgotVerifyOtp" aria-labelledby="forgot-heading">
                <div class="forgot-email-chip mb-3">
                  <div>
                    <small class="text-muted d-block">Kode OTP dikirim ke:</small>
                    <strong class="text-dark">{{ forgotForm.email }}</strong>
                  </div>
                  <button type="button" class="btn-change-email" @click="goBackToForgotEmail">
                    Ganti Email
                  </button>
                </div>

                <div class="input-group-modern mb-4">
                  <label for="forgot-otp" class="modern-label">
                    <span>Kode OTP (6 Digit Angka) <strong class="text-danger" aria-hidden="true">*</strong></span>
                  </label>
                  <span id="forgot-otp-hint" class="field-hint-above">
                    Masukkan tepat 6 digit angka dari email. Kode berlaku selama 10 menit.
                  </span>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-key field-icon" aria-hidden="true"></i>
                    <input id="forgot-otp"
                           ref="forgotOtpInputRef"
                           name="otp"
                           type="text"
                           inputmode="numeric"
                           autocomplete="one-time-code"
                           autocorrect="off"
                           autocapitalize="none"
                           spellcheck="false"
                           pattern="\d{6}"
                           maxlength="6"
                           enterkeyhint="next"
                           :value="forgotForm.otp"
                           @input="handleForgotOtpInput"
                           class="modern-input modern-input-accessible otp-single-input"
                           aria-describedby="forgot-otp-hint"
                           :aria-invalid="forgotError ? 'true' : 'false'"
                           placeholder="000000"
                           required />
                  </div>
                </div>

                <button type="submit" class="btn-modern-submit mb-3" :disabled="forgotVerifyingOtp">
                  <i v-if="forgotVerifyingOtp" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                  <i v-else class="fa-solid fa-shield-check" aria-hidden="true"></i>
                  <span>{{ forgotVerifyingOtp ? 'Memverifikasi OTP...' : 'Verifikasi Kode OTP' }}</span>
                </button>

                <div class="text-center">
                  <span class="small text-muted d-block mb-2">Belum menerima email kode OTP? Periksa juga folder Spam.</span>
                  <button type="button"
                          class="btn-resend-link"
                          :disabled="forgotSendingOtp || forgotResendCooldown > 0"
                          @click="resendForgotOtp">
                    <i v-if="forgotSendingOtp" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                    <i v-else class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                    <span v-if="forgotResendCooldown > 0">Kirim Ulang OTP ({{ forgotResendCooldown }}d)</span>
                    <span v-else>Kirim Ulang Kode OTP</span>
                  </button>
                </div>
              </form>

              <!-- STEP 3: RESET PASSWORD & KONFIRMASI PASSWORD -->
              <form v-else-if="forgotStep === 3" method="POST" @submit.prevent="submitForgotResetPassword" aria-labelledby="forgot-heading">
                <input type="email" name="username" autocomplete="username" :value="forgotForm.email" class="visually-hidden" tabindex="-1" aria-hidden="true" readonly />

                <div class="input-group-modern mb-3">
                  <label for="forgot-new-password" class="modern-label">
                    <span>Password Baru <strong class="text-danger" aria-hidden="true">*</strong></span>
                  </label>
                  <span id="forgot-password-hint" class="field-hint-above">
                    Minimal 6 karakter. Anda dapat menempelkan (paste) password dari pengelola sandi.
                  </span>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-lock field-icon" aria-hidden="true"></i>
                    <input id="forgot-new-password"
                           ref="forgotNewPasswordInputRef"
                           name="password"
                           :type="showForgotNewPass ? 'text' : 'password'"
                           v-model="forgotForm.password"
                           @blur="forgotPasswordTouched = true"
                           @input="forgotError = ''"
                           class="modern-input modern-input-accessible has-toggle"
                           :class="{ 'is-field-invalid': forgotPasswordTooShort }"
                           autocomplete="new-password"
                           minlength="6"
                           enterkeyhint="next"
                           :aria-describedby="forgotPasswordTooShort ? 'forgot-password-hint forgot-password-error' : 'forgot-password-hint'"
                           :aria-invalid="forgotPasswordTooShort ? 'true' : 'false'"
                           placeholder="Minimal 6 karakter"
                           required />
                    <button type="button"
                            class="field-toggle-btn"
                            :aria-pressed="showForgotNewPass ? 'true' : 'false'"
                            :aria-label="showForgotNewPass ? 'Sembunyikan password baru' : 'Tampilkan password baru'"
                            @click="showForgotNewPass = !showForgotNewPass">
                      <i :class="['fa-solid', showForgotNewPass ? 'fa-eye-slash' : 'fa-eye']" aria-hidden="true"></i>
                    </button>
                  </div>
                  <div v-if="forgotPasswordTooShort" id="forgot-password-error" class="field-error-inline">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <span>Password baru minimal harus terdiri dari 6 karakter.</span>
                  </div>
                </div>

                <div class="input-group-modern mb-4">
                  <label for="forgot-confirm-password" class="modern-label">
                    <span>Konfirmasi Password Baru <strong class="text-danger" aria-hidden="true">*</strong></span>
                  </label>
                  <span id="forgot-confirm-hint" class="field-hint-above">
                    Ketik ulang password baru yang sama persis untuk memastikan tidak ada salah ketik.
                  </span>
                  <div class="modern-field-wrapper">
                    <i class="fa-solid fa-lock field-icon" aria-hidden="true"></i>
                    <input id="forgot-confirm-password"
                           name="password_confirmation"
                           :type="showForgotConfirmPass ? 'text' : 'password'"
                           v-model="forgotForm.password_confirmation"
                           @blur="forgotConfirmTouched = true"
                           @input="forgotError = ''"
                           class="modern-input modern-input-accessible has-toggle"
                           :class="{ 'is-field-invalid': forgotPasswordMismatch }"
                           autocomplete="new-password"
                           minlength="6"
                           enterkeyhint="done"
                           :aria-describedby="forgotPasswordMismatch ? 'forgot-confirm-hint forgot-confirm-error' : 'forgot-confirm-hint'"
                           :aria-invalid="forgotPasswordMismatch ? 'true' : 'false'"
                           placeholder="Ulangi password baru Anda"
                           required />
                    <button type="button"
                            class="field-toggle-btn"
                            :aria-pressed="showForgotConfirmPass ? 'true' : 'false'"
                            :aria-label="showForgotConfirmPass ? 'Sembunyikan konfirmasi password' : 'Tampilkan konfirmasi password'"
                            @click="showForgotConfirmPass = !showForgotConfirmPass">
                      <i :class="['fa-solid', showForgotConfirmPass ? 'fa-eye-slash' : 'fa-eye']" aria-hidden="true"></i>
                    </button>
                  </div>
                  <div v-if="forgotPasswordMismatch" id="forgot-confirm-error" class="field-error-inline">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <span>Konfirmasi password belum cocok dengan password baru di atas.</span>
                  </div>
                </div>

                <button type="submit" class="btn-modern-submit" :disabled="forgotResetting">
                  <i v-if="forgotResetting" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                  <i v-else class="fa-solid fa-check-double" aria-hidden="true"></i>
                  <span>{{ forgotResetting ? 'Menyimpan Password Baru...' : 'Simpan Password Baru' }}</span>
                </button>
              </form>

              <!-- STEP 4: BERHASIL RESET PASSWORD -->
              <div v-else class="verification-success-box text-center p-4 rounded-4 bg-success-subtle border border-success">
                <div class="success-icon-bubble mx-auto mb-3">
                  <i class="fa-solid fa-circle-check text-success fa-2x" aria-hidden="true"></i>
                </div>
                <p class="small text-muted mb-4">
                  {{ forgotInfo || 'Password akun Pelanggan Setia Anda telah berhasil diubah. Silakan masuk menggunakan password baru.' }}
                </p>
                <button type="button" class="btn-modern-submit" @click="finishForgotToLogin">
                  <i class="fa-solid fa-right-to-bracket me-1" aria-hidden="true"></i>
                  <span>Masuk dengan Password Baru</span>
                </button>
              </div>
            </div>

            <!-- SUB-VIEW 2: REGISTER -->
            <div v-else>
              <!-- Verification link sent success state -->
              <div v-if="regSuccessMsg" class="verification-success-box text-center p-4 rounded-4 bg-success-subtle border border-success">
                <div class="success-icon-bubble mx-auto mb-3">
                  <i class="fa-solid fa-envelope-circle-check text-success fa-2x"></i>
                </div>
                <h5 class="fw-bold text-success mb-2">Link Verifikasi Telah Dikirim!</h5>
                <p class="small text-muted mb-3">{{ regSuccessMsg }}</p>
                <p class="small text-muted mb-4">
                  Silakan buka email Anda dan klik tautan verifikasi. Setelah itu Anda dapat masuk dan menikmati semua promo & poin!
                </p>
                <button type="button" class="btn-modern-submit" @click="authTab = 'login'">
                  <i class="fa-solid fa-right-to-bracket me-2"></i> Menuju Form Login
                </button>
              </div>

              <!-- Registration Inputs Form -->
              <form v-else @submit.prevent="submitRegister">
                <div v-if="regError" class="modern-alert alert-error mb-4">
                  <i class="fa-solid fa-triangle-exclamation alert-icon"></i>
                  <div class="alert-text">{{ regError }}</div>
                </div>

                <div class="form-row-2 mb-3">
                  <div class="input-group-modern">
                    <label class="modern-label">
                      <span>Nama Lengkap <strong class="text-danger">*</strong></span>
                    </label>
                    <div class="modern-field-wrapper">
                      <i class="fa-solid fa-user field-icon"></i>
                      <input type="text" v-model="regForm.name" class="modern-input" placeholder="Contoh: Muhammad Naufal" required />
                    </div>
                  </div>

                  <div class="input-group-modern">
                    <label class="modern-label">
                      <span>Jenis Kelamin <strong class="text-danger">*</strong></span>
                    </label>
                    <div class="gender-pill-group">
                      <label :class="['gender-pill', regForm.gender === 'Laki-laki' ? 'active' : '']">
                        <input type="radio" value="Laki-laki" v-model="regForm.gender" class="d-none" />
                        <i class="fa-solid fa-mars"></i>
                        <span>Laki-laki</span>
                      </label>
                      <label :class="['gender-pill', regForm.gender === 'Perempuan' ? 'active' : '']">
                        <input type="radio" value="Perempuan" v-model="regForm.gender" class="d-none" />
                        <i class="fa-solid fa-venus"></i>
                        <span>Perempuan</span>
                      </label>
                    </div>
                  </div>
                </div>

                <div class="form-row-2 mb-3">
                  <div class="input-group-modern">
                    <label class="modern-label">
                      <span>Email Valid <strong class="text-danger">*</strong></span>
                    </label>
                    <div class="modern-field-wrapper">
                      <i class="fa-solid fa-envelope field-icon"></i>
                      <input type="email" v-model="regForm.email" class="modern-input" placeholder="nama@gmail.com" required />
                    </div>
                  </div>

                  <div class="input-group-modern">
                    <label class="modern-label">
                      <span>Password Login <strong class="text-danger">*</strong></span>
                    </label>
                    <div class="modern-field-wrapper">
                      <i class="fa-solid fa-lock field-icon"></i>
                      <input :type="showRegPassword ? 'text' : 'password'" 
                             v-model="regForm.password" 
                             class="modern-input has-toggle" 
                             placeholder="Minimal 6 karakter" 
                             required />
                      <button type="button" class="field-toggle-btn" @click="showRegPassword = !showRegPassword" tabindex="-1">
                        <i :class="['fa-solid', showRegPassword ? 'fa-eye-slash' : 'fa-eye']"></i>
                      </button>
                    </div>
                  </div>
                </div>

                <div class="form-row-2 mb-3">
                  <div class="input-group-modern">
                    <label class="modern-label">
                      <span>Nomor HP / WhatsApp <strong class="text-danger">*</strong></span>
                    </label>
                    <div class="modern-field-wrapper">
                      <i class="fa-brands fa-whatsapp field-icon text-success"></i>
                      <input type="tel" v-model="regForm.whatsapp" class="modern-input font-mono" placeholder="081298765432" required />
                    </div>
                  </div>

                  <div class="input-group-modern">
                    <label class="modern-label">
                      <span>Pekerjaan Saat Ini <strong class="text-danger">*</strong></span>
                    </label>
                    <div class="modern-field-wrapper">
                      <i class="fa-solid fa-briefcase field-icon"></i>
                      <input type="text" v-model="regForm.occupation" class="modern-input" placeholder="Contoh: Karyawan Swasta" required />
                    </div>
                  </div>
                </div>

                <!-- Multi-store Selection -->
                <div class="input-group-modern mb-3">
                  <label class="modern-label">
                    <span><i class="fa-solid fa-store text-danger me-1"></i> Pilih Cabang Toko Langganan</span>
                    <span class="text-muted small fw-normal">(Bisa pilih lebih dari satu)</span>
                  </label>
                  <div class="modern-store-selection-box">
                    <label v-for="st in allStores" :key="st.id" 
                           :class="['store-select-item', regForm.store_ids.includes(st.id) ? 'selected' : '']">
                      <input type="checkbox" :value="st.id" v-model="regForm.store_ids" class="modern-checkbox" />
                      <div class="store-item-info">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                          <strong class="store-item-name">{{ st.name }}</strong>
                          <span class="store-item-code">{{ st.code }}</span>
                        </div>
                        <p class="store-item-address">{{ st.address }}</p>
                      </div>
                    </label>
                  </div>
                </div>

                <div class="input-group-modern mb-4">
                  <label class="modern-label">
                    <span>Alamat Pengiriman Lengkap <strong class="text-danger">*</strong></span>
                  </label>
                  <div class="modern-field-wrapper textarea-wrapper">
                    <i class="fa-solid fa-map-location-dot field-icon textarea-icon"></i>
                    <textarea v-model="regForm.address" rows="3" class="modern-input modern-textarea" placeholder="Nama Jalan, No. Rumah, RT/RW, Patokan..." required></textarea>
                  </div>
                </div>

                <button type="submit" class="btn-modern-submit btn-submit-gold" :disabled="registering">
                  <i v-if="registering" class="fa-solid fa-spinner fa-spin"></i>
                  <i v-else class="fa-solid fa-paper-plane"></i>
                  <span>{{ registering ? 'Mendaftarkan Akun...' : 'Daftar & Kirim Email Verifikasi' }}</span>
                </button>
              </form>

              <GoogleLoginButton
                label="Daftar Cepat dengan Google"
                return-to="/customer/profile"
              />
            </div>
          </div>
        </div>

      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import AppLayout from '@/Layouts/AppLayout.vue'
import KiriminAjaRegionForm from '@/Components/KiriminAjaRegionForm.vue'
import GoogleLoginButton from '@/Components/GoogleLoginButton.vue'

const props = defineProps({
  initialClient: {
    type: Object,
    default: null
  },
  allStores: {
    type: Array,
    default: () => []
  },
  activePromos: {
    type: Array,
    default: () => []
  },
  claimFeedback: {
    type: Object,
    default: null
  },
  pendingClaim: {
    type: Object,
    default: null
  },
  pendingGoogleOtp: {
    type: Object,
    default: null
  }
})

const customer = ref(props.initialClient)
const isLoggedIn = computed(() => !!customer.value && !!customer.value.id)
const customerInitial = computed(() => {
  const name = (customer.value?.name || 'P').trim()
  return name.charAt(0).toUpperCase()
})
const claimBanner = ref(props.claimFeedback || null)
const pendingClaimInfo = ref(props.pendingClaim || null)

// Tabs inside dashboard
const activeTab = ref('points')

// Guest Portal Auth Tabs
const authTab = ref(props.pendingGoogleOtp && !props.initialClient ? 'google_otp' : 'login') // 'login', 'register', 'forgot', or 'google_otp'
const loggingIn = ref(false)
const loginError = ref('')
const loginSuccessMsg = ref('')
const showResendActivation = ref(false)
const resendingActivation = ref(false)

// Google OAuth Mandatory OTP Verification State
const googleOtpState = ref(props.pendingGoogleOtp || null)
const googleOtpCode = ref('')
const googleOtpError = ref('')
const googleOtpInfo = ref(
  props.pendingGoogleOtp?.email
    ? `Kode OTP 6 digit telah dikirim ke email ${props.pendingGoogleOtp.email}.`
    : ''
)
const googleOtpVerifying = ref(false)
const googleOtpResending = ref(false)
const googleOtpCancelling = ref(false)
const googleOtpCooldown = ref(Number(props.pendingGoogleOtp?.resend_wait || 0))
let googleOtpCooldownTimer = null
const googleOtpHeadingRef = ref(null)
const googleOtpInputRef = ref(null)

const startGoogleOtpCooldown = (seconds = 60) => {
  if (googleOtpCooldownTimer) clearInterval(googleOtpCooldownTimer)
  googleOtpCooldown.value = Math.max(0, Number(seconds) || 0)
  if (googleOtpCooldown.value <= 0) return
  googleOtpCooldownTimer = setInterval(() => {
    if (googleOtpCooldown.value <= 1) {
      googleOtpCooldown.value = 0
      clearInterval(googleOtpCooldownTimer)
      googleOtpCooldownTimer = null
    } else {
      googleOtpCooldown.value -= 1
    }
  }, 1000)
}

const handleGoogleOtpInput = (event) => {
  const digits = String(event.target.value || '').replace(/\D/g, '').slice(0, 6)
  googleOtpCode.value = digits
  if (event.target.value !== digits) {
    event.target.value = digits
  }
  googleOtpError.value = ''
}

const submitGoogleVerifyOtp = async () => {
  const otp = (googleOtpCode.value || '').replace(/\D/g, '')
  if (otp.length !== 6) {
    googleOtpError.value = 'Kode OTP harus terdiri dari tepat 6 digit angka.'
    googleOtpInputRef.value?.focus()
    return
  }

  try {
    googleOtpVerifying.value = true
    googleOtpError.value = ''

    const params = new URLSearchParams(window.location.search)
    const activeClaimToken = pendingClaimInfo.value?.token || params.get('claim_token') || ''
    const res = await axios.post('/api/v1/customer/google-otp/verify', {
      otp,
      ...(activeClaimToken ? { claim_token: activeClaimToken } : {})
    })

    if (res.data?.success && res.data?.client) {
      if (res.data.claim_result) {
        claimBanner.value = {
          success: !!res.data.claim_result.success,
          message: res.data.claim_result.message || res.data.message
        }
        pendingClaimInfo.value = null
      }
      googleOtpState.value = null
      googleOtpCode.value = ''
      googleOtpInfo.value = ''
      syncCustomerData(res.data.client)

      const returnTo = res.data.return_to || '/customer/profile'
      if (returnTo && !returnTo.startsWith('/customer/profile')) {
        const sep = returnTo.includes('?') ? '&' : '?'
        router.visit(`${returnTo}${sep}google_login=success`)
        return
      }

      authTab.value = 'login'
    }
  } catch (err) {
    googleOtpError.value = err.response?.data?.message || 'Kode OTP tidak valid atau sudah kedaluwarsa.'
    if (err.response?.data?.expired || err.response?.data?.locked) {
      googleOtpCode.value = ''
    }
    googleOtpInputRef.value?.focus()
  } finally {
    googleOtpVerifying.value = false
  }
}

const resendGoogleOtp = async () => {
  if (googleOtpCooldown.value > 0 || googleOtpResending.value) return
  try {
    googleOtpResending.value = true
    googleOtpError.value = ''
    const res = await axios.post('/api/v1/customer/google-otp/resend')
    if (res.data?.success) {
      googleOtpCode.value = ''
      googleOtpInfo.value = res.data.message || 'Kode OTP baru telah dikirim ulang ke email Google Anda.'
      startGoogleOtpCooldown(res.data.resend_wait || 60)
      await nextTick()
      googleOtpInputRef.value?.focus()
    }
  } catch (err) {
    googleOtpError.value = err.response?.data?.message || 'Gagal mengirim ulang kode OTP.'
    if (err.response?.data?.resend_wait) {
      startGoogleOtpCooldown(err.response.data.resend_wait)
    }
    if (err.response?.data?.expired) {
      googleOtpState.value = null
      authTab.value = 'login'
      loginError.value = err.response.data.message
    }
  } finally {
    googleOtpResending.value = false
  }
}

const cancelGoogleOtp = async () => {
  try {
    googleOtpCancelling.value = true
    await axios.post('/api/v1/customer/google-otp/cancel')
  } catch (e) {
  } finally {
    googleOtpCancelling.value = false
    googleOtpState.value = null
    googleOtpCode.value = ''
    googleOtpError.value = ''
    googleOtpInfo.value = ''
    authTab.value = 'login'
  }
}

const loginForm = ref({
  email: '',
  password: ''
})

const showPassword = ref(false)
const showRegPassword = ref(false)

// Forgot Password OTP Flow State
const forgotStep = ref(1) // 1: email, 2: otp, 3: reset password, 4: done
const forgotSendingOtp = ref(false)
const forgotVerifyingOtp = ref(false)
const forgotResetting = ref(false)
const forgotError = ref('')
const forgotInfo = ref('')
const forgotResendCooldown = ref(0)
let forgotCooldownTimer = null

const showForgotNewPass = ref(false)
const showForgotConfirmPass = ref(false)
const forgotPasswordTouched = ref(false)
const forgotConfirmTouched = ref(false)

const forgotHeadingRef = ref(null)
const forgotEmailInputRef = ref(null)
const forgotOtpInputRef = ref(null)
const forgotNewPasswordInputRef = ref(null)

const forgotForm = ref({
  email: '',
  otp: '',
  reset_token: '',
  password: '',
  password_confirmation: ''
})

const forgotPasswordTooShort = computed(() => {
  return forgotPasswordTouched.value && forgotForm.value.password.length > 0 && forgotForm.value.password.length < 6
})

const forgotPasswordMismatch = computed(() => {
  return forgotConfirmTouched.value &&
    forgotForm.value.password_confirmation.length > 0 &&
    forgotForm.value.password !== forgotForm.value.password_confirmation
})

const startForgotCooldown = (seconds = 60) => {
  if (forgotCooldownTimer) clearInterval(forgotCooldownTimer)
  forgotResendCooldown.value = seconds
  forgotCooldownTimer = setInterval(() => {
    if (forgotResendCooldown.value <= 1) {
      forgotResendCooldown.value = 0
      clearInterval(forgotCooldownTimer)
      forgotCooldownTimer = null
    } else {
      forgotResendCooldown.value -= 1
    }
  }, 1000)
}

const focusStepTarget = async (step) => {
  await nextTick()
  if (step === 1 && forgotEmailInputRef.value) {
    forgotEmailInputRef.value.focus()
  } else if (step === 2 && forgotOtpInputRef.value) {
    forgotOtpInputRef.value.focus()
  } else if (step === 3 && forgotNewPasswordInputRef.value) {
    forgotNewPasswordInputRef.value.focus()
  } else if (forgotHeadingRef.value) {
    forgotHeadingRef.value.focus()
  }
}

const openForgotPassword = () => {
  forgotError.value = ''
  forgotInfo.value = ''
  loginError.value = ''
  loginSuccessMsg.value = ''
  forgotStep.value = 1
  forgotPasswordTouched.value = false
  forgotConfirmTouched.value = false
  forgotForm.value = {
    email: loginForm.value.email || forgotForm.value.email || '',
    otp: '',
    reset_token: '',
    password: '',
    password_confirmation: ''
  }
  authTab.value = 'forgot'
  focusStepTarget(1)
}

const closeForgotPassword = () => {
  forgotError.value = ''
  forgotInfo.value = ''
  authTab.value = 'login'
}

const goBackToForgotEmail = () => {
  forgotError.value = ''
  forgotInfo.value = ''
  forgotForm.value.otp = ''
  forgotStep.value = 1
  focusStepTarget(1)
}

const handleForgotOtpInput = (event) => {
  const digits = String(event.target.value || '').replace(/\D/g, '').slice(0, 6)
  forgotForm.value.otp = digits
  if (event.target.value !== digits) {
    event.target.value = digits
  }
  forgotError.value = ''
}

const submitForgotSendOtp = async () => {
  const email = (forgotForm.value.email || '').trim()
  if (!email) {
    forgotError.value = 'Mohon masukkan alamat email yang terdaftar.'
    return
  }

  try {
    forgotSendingOtp.value = true
    forgotError.value = ''
    forgotInfo.value = ''

    const res = await axios.post('/api/v1/customer/forgot-password/send-otp', { email })
    if (res.data?.success) {
      forgotForm.value.email = res.data.email || email
      forgotForm.value.otp = ''
      forgotInfo.value = res.data.message || 'Kode OTP 6 digit telah dikirim ke email Anda.'
      forgotStep.value = 2
      startForgotCooldown(60)
      focusStepTarget(2)
    }
  } catch (err) {
    forgotError.value = err.response?.data?.message || 'Gagal mengirim kode OTP. Periksa email Anda dan coba lagi.'
  } finally {
    forgotSendingOtp.value = false
  }
}

const resendForgotOtp = async () => {
  if (forgotResendCooldown.value > 0 || forgotSendingOtp.value) return
  try {
    forgotSendingOtp.value = true
    forgotError.value = ''
    const res = await axios.post('/api/v1/customer/forgot-password/send-otp', {
      email: forgotForm.value.email
    })
    if (res.data?.success) {
      forgotForm.value.otp = ''
      forgotInfo.value = res.data.message || 'Kode OTP baru telah dikirim ulang ke email Anda.'
      startForgotCooldown(60)
      focusStepTarget(2)
    }
  } catch (err) {
    forgotError.value = err.response?.data?.message || 'Gagal mengirim ulang kode OTP.'
  } finally {
    forgotSendingOtp.value = false
  }
}

const submitForgotVerifyOtp = async () => {
  const otp = (forgotForm.value.otp || '').replace(/\D/g, '')
  if (otp.length !== 6) {
    forgotError.value = 'Kode OTP harus terdiri dari tepat 6 digit angka.'
    forgotOtpInputRef.value?.focus()
    return
  }

  try {
    forgotVerifyingOtp.value = true
    forgotError.value = ''
    forgotInfo.value = ''

    const res = await axios.post('/api/v1/customer/forgot-password/verify-otp', {
      email: forgotForm.value.email,
      otp
    })

    if (res.data?.success && res.data?.reset_token) {
      forgotForm.value.reset_token = res.data.reset_token
      forgotForm.value.password = ''
      forgotForm.value.password_confirmation = ''
      forgotPasswordTouched.value = false
      forgotConfirmTouched.value = false
      forgotInfo.value = res.data.message || 'Kode OTP terverifikasi! Silakan buat password baru Anda.'
      forgotStep.value = 3
      focusStepTarget(3)
    }
  } catch (err) {
    forgotError.value = err.response?.data?.message || 'Kode OTP tidak valid atau sudah kedaluwarsa.'
    forgotOtpInputRef.value?.focus()
  } finally {
    forgotVerifyingOtp.value = false
  }
}

const submitForgotResetPassword = async () => {
  forgotPasswordTouched.value = true
  forgotConfirmTouched.value = true
  forgotError.value = ''

  if ((forgotForm.value.password || '').length < 6) {
    forgotError.value = 'Password baru minimal harus terdiri dari 6 karakter.'
    forgotNewPasswordInputRef.value?.focus()
    return
  }

  if (forgotForm.value.password !== forgotForm.value.password_confirmation) {
    forgotError.value = 'Konfirmasi password tidak cocok dengan password baru.'
    return
  }

  try {
    forgotResetting.value = true
    const res = await axios.post('/api/v1/customer/forgot-password/reset', {
      email: forgotForm.value.email,
      reset_token: forgotForm.value.reset_token,
      password: forgotForm.value.password,
      password_confirmation: forgotForm.value.password_confirmation
    })

    if (res.data?.success) {
      forgotInfo.value = res.data.message || 'Password berhasil diperbarui!'
      forgotStep.value = 4
      focusStepTarget(4)
    }
  } catch (err) {
    forgotError.value = err.response?.data?.message || 'Gagal memperbarui password. Silakan coba lagi.'
    if (err.response?.data?.expired) {
      forgotStep.value = 1
      focusStepTarget(1)
    }
  } finally {
    forgotResetting.value = false
  }
}

const finishForgotToLogin = () => {
  loginForm.value.email = forgotForm.value.email
  loginForm.value.password = ''
  loginError.value = ''
  loginSuccessMsg.value = 'Password berhasil diubah. Silakan masuk menggunakan password baru Anda.'
  forgotStep.value = 1
  forgotError.value = ''
  forgotInfo.value = ''
  authTab.value = 'login'
}

const registering = ref(false)
const regError = ref('')
const regSuccessMsg = ref('')

const regForm = ref({
  name: '',
  gender: 'Laki-laki',
  email: '',
  password: '',
  whatsapp: '',
  occupation: 'Karyawan Swasta',
  address: '',
  store_ids: props.allStores.length > 0 ? [props.allStores[0].id] : []
})

// Profile Form Edit
const savingProfile = ref(false)
const profileUpdateSuccess = ref('')
const profileForm = ref({
  name: '',
  gender: 'Laki-laki',
  whatsapp: '',
  occupation: '',
  address: ''
})

// Stores Form Edit
const savingStores = ref(false)
const storeUpdateSuccess = ref('')
const selectedStoreIds = ref([])

// Buku Alamat State
const showAddressForm = ref(false)
const savingAddress = ref(false)
const editingAddressId = ref(null)
const blankAddressForm = () => ({
  label: 'Rumah',
  recipient_name: customer.value?.name || '',
  phone: customer.value?.whatsapp || '',
  province_id: '',
  province_name: '',
  city_id: '',
  city_name: '',
  district_id: '',
  district_name: '',
  subdistrict_id: '',
  subdistrict_name: '',
  postal_code: '',
  address: '',
  address_note: '',
  latitude: null,
  longitude: null,
  geo_address: '',
  is_default: !(customer.value?.addresses?.length > 0),
})
const addressForm = ref(blankAddressForm())

const openNewAddressForm = () => {
  editingAddressId.value = null
  addressForm.value = blankAddressForm()
  showAddressForm.value = true
}

const editSavedAddress = (addr) => {
  editingAddressId.value = addr.id
  addressForm.value = {
    label: addr.label || 'Rumah',
    recipient_name: addr.recipient_name || customer.value?.name || '',
    phone: addr.phone || customer.value?.whatsapp || '',
    province_id: addr.province_id,
    province_name: addr.province_name,
    city_id: addr.city_id,
    city_name: addr.city_name,
    district_id: addr.district_id,
    district_name: addr.district_name,
    subdistrict_id: addr.subdistrict_id,
    subdistrict_name: addr.subdistrict_name,
    postal_code: addr.postal_code || '',
    address: addr.address || '',
    address_note: addr.address_note || '',
    latitude: addr.latitude,
    longitude: addr.longitude,
    geo_address: addr.geo_address || '',
    is_default: Boolean(addr.is_default),
  }
  showAddressForm.value = true
}

const cancelAddressForm = () => {
  showAddressForm.value = false
  editingAddressId.value = null
}

const submitAddressForm = async () => {
  const f = addressForm.value
  if (!f.province_id || !f.city_id || !f.district_id || !f.subdistrict_id || !/^\d{5}$/.test(String(f.postal_code || '')) || !f.address || f.address.trim().length < 10 || f.latitude === null || f.longitude === null) {
    alert('Mohon lengkapi Provinsi, Kota, Kecamatan, Kelurahan, Kode Pos (5 digit), Alamat Lengkap (min 10 karakter), serta tandai titik lokasi di peta.')
    return
  }

  savingAddress.value = true
  try {
    const payload = {
      ...f,
      client_id: customer.value.id,
      email: customer.value.email,
    }
    const res = editingAddressId.value
      ? await axios.put(`/api/v1/customer/addresses/${editingAddressId.value}`, payload)
      : await axios.post('/api/v1/customer/addresses', payload)

    if (res.data?.success) {
      customer.value.addresses = res.data.addresses || []
      syncCustomerData(customer.value)
      showAddressForm.value = false
      editingAddressId.value = null
    }
  } catch (err) {
    alert(err.response?.data?.message || 'Gagal menyimpan alamat.')
  } finally {
    savingAddress.value = false
  }
}

const setDefaultAddress = async (id) => {
  try {
    const res = await axios.post(`/api/v1/customer/addresses/${id}/default`, {
      client_id: customer.value.id,
      email: customer.value.email,
    })
    if (res.data?.success) {
      customer.value.addresses = res.data.addresses || []
      syncCustomerData(customer.value)
    }
  } catch (err) {
    alert(err.response?.data?.message || 'Gagal mengubah alamat utama.')
  }
}

const deleteSavedAddress = async (id) => {
  if (!confirm('Hapus alamat ini dari buku alamat?')) return
  try {
    const res = await axios.delete(`/api/v1/customer/addresses/${id}`, {
      data: { client_id: customer.value.id, email: customer.value.email },
    })
    if (res.data?.success) {
      customer.value.addresses = res.data.addresses || []
      syncCustomerData(customer.value)
    }
  } catch (err) {
    alert(err.response?.data?.message || 'Gagal menghapus alamat.')
  }
}

const totalEarnedPoints = computed(() => {
  if (!customer.value?.point_transactions) return 0
  return customer.value.point_transactions
    .filter(tx => tx.points > 0)
    .reduce((sum, tx) => sum + tx.points, 0)
})

const syncCustomerData = (clientData) => {
  customer.value = clientData
  if (clientData) {
    profileForm.value = {
      name: clientData.name || '',
      gender: clientData.gender || 'Laki-laki',
      whatsapp: clientData.whatsapp || '',
      occupation: clientData.occupation || '',
      address: clientData.address || ''
    }
    selectedStoreIds.value = (clientData.stores || []).map(s => s.id)
    localStorage.setItem('naumil_customer_session', JSON.stringify(clientData))
    localStorage.setItem('naumil_user', JSON.stringify(clientData))
    window.dispatchEvent(new CustomEvent('naumil-customer-updated', { detail: clientData }))
  }
}

const claimPendingTokenIfReady = async (clientEmail = null) => {
  const params = new URLSearchParams(window.location.search)
  const token = pendingClaimInfo.value?.token || params.get('claim_token') || ''
  if (!token) return
  try {
    const res = await axios.post('/api/v1/customer/claim-point', {
      claim_token: token,
      ...(clientEmail ? { email: clientEmail } : {})
    })
    if (res.data) {
      claimBanner.value = {
        success: !!res.data.success,
        message: res.data.message || 'Status klaim poin diperbarui.'
      }
      pendingClaimInfo.value = null
      if (res.data.client) {
        syncCustomerData(res.data.client)
      }
      // Bersihkan ?claim_token dari URL agar tidak diklaim ulang saat refresh
      if (params.has('claim_token')) {
        params.delete('claim_token')
        const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '')
        window.history.replaceState({}, '', cleanUrl)
      }
    }
  } catch (e) {
    // Jika 401 (belum login), biarkan banner pendingClaimInfo tetap tampil
  }
}

const fetchProfileData = async () => {
  try {
    const res = await axios.get('/api/v1/customer/profile-data')
    if (res.data.success && res.data.client) {
      syncCustomerData(res.data.client)
      await claimPendingTokenIfReady(res.data.client.email)
    }
  } catch (err) {
    // Check local storage fallback
    const cached = localStorage.getItem('naumil_customer_session')
    if (cached) {
      try {
        const client = JSON.parse(cached)
        if (client.email) {
          const res2 = await axios.get(`/api/v1/customer/profile-data?email=${encodeURIComponent(client.email)}`)
          if (res2.data.success && res2.data.client) {
            syncCustomerData(res2.data.client)
            await claimPendingTokenIfReady(res2.data.client.email)
          }
        }
      } catch (e) {}
    }
  }
}

const submitLogin = async () => {
  try {
    loggingIn.value = true
    loginError.value = ''
    showResendActivation.value = false

    const params = new URLSearchParams(window.location.search)
    const activeClaimToken = pendingClaimInfo.value?.token || params.get('claim_token') || ''
    const payload = {
      ...loginForm.value,
      ...(activeClaimToken ? { claim_token: activeClaimToken } : {})
    }

    const res = await axios.post('/api/v1/customer/login-loyalty', payload)
    if (res.data.success) {
      if (res.data.claim_result) {
        claimBanner.value = {
          success: !!res.data.claim_result.success,
          message: res.data.claim_result.message || res.data.message
        }
        pendingClaimInfo.value = null
      }
      syncCustomerData(res.data.client)
      await fetchProfileData()
    }
  } catch (err) {
    loginError.value = err.response?.data?.message || 'Login gagal. Periksa kembali email dan password Anda.'
    if (err.response?.data?.is_unverified) {
      showResendActivation.value = true
    }
  } finally {
    loggingIn.value = false
  }
}

const handleResendActivation = async () => {
  if (!loginForm.value.email) return
  try {
    resendingActivation.value = true
    const res = await axios.post('/api/v1/customer/resend-activation', { email: loginForm.value.email })
    alert(res.data.message || 'Link aktivasi baru telah dikirimkan ke email Anda.')
  } catch (e) {
    alert(e.response?.data?.message || 'Gagal mengirim ulang aktivasi.')
  } finally {
    resendingActivation.value = false
  }
}

const submitRegister = async () => {
  try {
    registering.value = true
    regError.value = ''
    regSuccessMsg.value = ''

    const params = new URLSearchParams(window.location.search)
    const activeClaimToken = pendingClaimInfo.value?.token || params.get('claim_token') || ''
    const payload = {
      ...regForm.value,
      ...(activeClaimToken ? { claim_token: activeClaimToken } : {})
    }

    const res = await axios.post('/api/v1/customer/register-loyalty', payload)
    if (res.data.success) {
      regSuccessMsg.value = res.data.message
    }
  } catch (err) {
    regError.value = err.response?.data?.message || 'Gagal mendaftarkan akun. Silakan periksa formulir.'
  } finally {
    registering.value = false
  }
}

const submitProfileUpdate = async () => {
  try {
    savingProfile.value = true
    profileUpdateSuccess.value = ''

    const res = await axios.post('/api/v1/customer/update-profile', {
      ...profileForm.value,
      client_id: customer.value.id
    })

    if (res.data.success) {
      profileUpdateSuccess.value = res.data.message
      syncCustomerData(res.data.client)
      setTimeout(() => {
        profileUpdateSuccess.value = ''
      }, 3500)
    }
  } catch (err) {
    alert(err.response?.data?.message || 'Gagal memperbarui profil.')
  } finally {
    savingProfile.value = false
  }
}

const submitStoresUpdate = async () => {
  try {
    savingStores.value = true
    storeUpdateSuccess.value = ''

    const res = await axios.post('/api/v1/customer/update-stores', {
      store_ids: selectedStoreIds.value,
      client_id: customer.value.id
    })

    if (res.data.success) {
      storeUpdateSuccess.value = res.data.message
      await fetchProfileData()
      setTimeout(() => {
        storeUpdateSuccess.value = ''
      }, 3500)
    }
  } catch (err) {
    alert(err.response?.data?.message || 'Gagal memperbarui toko langganan.')
  } finally {
    savingStores.value = false
  }
}

const handleLogout = async () => {
  if (!confirm('Apakah Anda yakin ingin keluar dari akun Pelanggan Setia?')) return

  try {
    await axios.post('/api/v1/customer/logout')
  } catch (e) {}

  localStorage.removeItem('naumil_customer_session')
  localStorage.removeItem('naumil_user')
  window.dispatchEvent(new CustomEvent('naumil-customer-updated', { detail: null }))
  customer.value = null
  router.visit('/')
}

const formatNumber = (num) => {
  if (!num) return '0'
  return new Intl.NumberFormat('id-ID').format(num)
}

const formatDate = (dateStr) => {
  if (!dateStr) return '-'
  const d = new Date(dateStr)
  return d.toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  }) + ' WIB'
}

const formatOptions = (options) => {
  if (!options) return ''
  if (Array.isArray(options)) {
    return options.map(o => o.name || o).join(', ')
  }
  return ''
}

const getStatusBadgeClass = (status) => {
  switch (status) {
    case 'Order Ready': return 'bg-success text-white'
    case 'Order On Delivery': return 'bg-info text-dark'
    case 'Order On Packaging': return 'bg-warning text-dark'
    case 'Order On Proses': return 'bg-primary text-white'
    case 'Order Reject': return 'bg-danger text-white'
    default: return 'bg-secondary text-white'
  }
}

onMounted(async () => {
  const params = new URLSearchParams(window.location.search)
  const googleError = params.get('google_error')
  const googleLogin = params.get('google_login')
  const googleOtpParam = params.get('google_otp')

  if (googleError) {
    loginError.value = googleError
    params.delete('google_error')
    const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '')
    window.history.replaceState({}, '', cleanUrl)
  } else if (googleLogin === 'success') {
    loginSuccessMsg.value = 'Berhasil masuk menggunakan akun Google!'
    params.delete('google_login')
    const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '')
    window.history.replaceState({}, '', cleanUrl)
  }

  if (googleOtpParam) {
    params.delete('google_otp')
    const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '')
    window.history.replaceState({}, '', cleanUrl)
  }

  if (props.initialClient) {
    syncCustomerData(props.initialClient)
  } else if (googleOtpState.value) {
    // Pastikan sesi lokal lama dibersihkan agar tidak mem-bypass verifikasi OTP Google
    localStorage.removeItem('naumil_customer_session')
    localStorage.removeItem('naumil_user')
    window.dispatchEvent(new CustomEvent('naumil-customer-updated', { detail: null }))
    authTab.value = 'google_otp'
    if (googleOtpCooldown.value > 0) {
      startGoogleOtpCooldown(googleOtpCooldown.value)
    }
    await nextTick()
    googleOtpInputRef.value?.focus()
  } else {
    fetchProfileData()
    // Jika dibuka dari tautan ?forgot=1 (mis. dari modal login StoreFront / Campaign)
    if (params.get('forgot') === '1') {
      const prefillEmail = params.get('email') || ''
      if (prefillEmail) {
        loginForm.value.email = prefillEmail
      }
      openForgotPassword()
    }
  }
})

onBeforeUnmount(() => {
  if (forgotCooldownTimer) {
    clearInterval(forgotCooldownTimer)
    forgotCooldownTimer = null
  }
  if (googleOtpCooldownTimer) {
    clearInterval(googleOtpCooldownTimer)
    googleOtpCooldownTimer = null
  }
})
</script>

<style scoped>
.customer-profile-page {
  background-color: #f8fafc;
  min-height: calc(100vh - 160px);
}

.max-w-800 {
  max-width: 780px;
}

/* Membership VIP Card — Refined, High-Contrast, Zero Duplication */
.membership-vip-card {
  background: linear-gradient(135deg, #3b071e 0%, #7f1035 55%, #9f1239 100%);
  color: #ffffff;
  border-radius: 22px;
  position: relative;
  overflow: clip;
  padding: 1.75rem 2rem;
  border: 1px solid rgba(251, 191, 36, 0.28);
  box-shadow: 0 14px 36px -10px rgba(76, 5, 25, 0.35), 0 4px 12px rgba(0, 0, 0, 0.08);
}

.vip-pattern-overlay {
  position: absolute;
  inset: 0;
  background-image:
    radial-gradient(circle at 88% 18%, rgba(251, 191, 36, 0.2) 0%, transparent 45%),
    radial-gradient(circle at 12% 95%, rgba(244, 63, 94, 0.25) 0%, transparent 50%);
  pointer-events: none;
}

.vip-card-content {
  position: relative;
  z-index: 1;
}

.vip-hero-layout {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1.5rem;
  flex-wrap: wrap;
}

.vip-identity {
  display: flex;
  align-items: center;
  gap: 1.15rem;
  min-inline-size: 0;
  flex: 1 1 320px;
}

.vip-avatar {
  width: 64px;
  height: 64px;
  border-radius: 18px;
  background: linear-gradient(135deg, #fde68a 0%, #f59e0b 100%);
  border: 2px solid rgba(255, 255, 255, 0.35);
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.24);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  overflow: clip;
}

.vip-avatar-img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.vip-avatar-initial {
  font-family: var(--font-display, inherit);
  font-size: 1.65rem;
  font-weight: 800;
  color: #4c0519;
  line-height: 1;
}

.vip-identity-body {
  min-inline-size: 0;
  flex: 1;
}

.vip-badge-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem;
  margin-bottom: 0.45rem;
}

.badge-vip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  background: rgba(251, 191, 36, 0.18);
  color: #fde68a;
  border: 1px solid rgba(251, 191, 36, 0.4);
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.06em;
}

.badge-verified {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  background: rgba(16, 185, 129, 0.2);
  color: #6ee7b7;
  border: 1px solid rgba(52, 211, 153, 0.4);
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 700;
}

.vip-name {
  font-family: var(--font-display, inherit);
  font-weight: 800;
  font-size: clamp(1.3rem, 1.05rem + 1vw, 1.8rem);
  color: #ffffff;
  line-height: 1.2;
  margin: 0 0 0.45rem 0;
  text-wrap: balance;
  overflow-wrap: break-word;
}

.vip-meta-list {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.55rem 1rem;
  font-size: 0.84rem;
  color: rgba(255, 255, 255, 0.86);
}

.vip-meta-item {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  min-inline-size: 0;
  overflow-wrap: anywhere;
}

.vip-meta-item i {
  color: rgba(253, 230, 138, 0.9);
  font-size: 0.82rem;
}

.vip-meta-action {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  background: rgba(255, 255, 255, 0.12);
  border: 1px dashed rgba(255, 255, 255, 0.38);
  color: #fef3c7;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 0.76rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.18s ease, border-color 0.18s ease;
}

.vip-meta-action:hover {
  background: rgba(255, 255, 255, 0.22);
  border-color: rgba(253, 230, 138, 0.75);
}

.vip-actions-group {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.6rem;
  flex-shrink: 0;
}

.vip-btn-primary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  min-block-size: 42px;
  padding: 0.55rem 1.15rem;
  border-radius: 12px;
  background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
  color: #451a03;
  font-size: 0.86rem;
  font-weight: 800;
  text-decoration: none;
  border: none;
  box-shadow: 0 6px 18px rgba(245, 158, 11, 0.32);
  transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
}

.vip-btn-primary:hover {
  transform: translateY(-1px);
  filter: brightness(1.05);
  box-shadow: 0 10px 22px rgba(245, 158, 11, 0.4);
  color: #451a03;
}

.vip-btn-ghost {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  min-block-size: 42px;
  padding: 0.55rem 1rem;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.12);
  color: #ffffff;
  border: 1px solid rgba(255, 255, 255, 0.28);
  font-size: 0.84rem;
  font-weight: 700;
  cursor: pointer;
  backdrop-filter: blur(6px);
  transition: background-color 0.18s ease, border-color 0.18s ease, transform 0.18s ease;
}

.vip-btn-ghost:hover {
  background: rgba(255, 255, 255, 0.22);
  border-color: rgba(255, 255, 255, 0.5);
  transform: translateY(-1px);
}

/* Horizontal Responsive 4-Column KPI Grid */
.stats-kpi-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.9rem;
}

.kpi-stat-card {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  padding: 1.05rem 1.15rem;
  display: flex;
  align-items: center;
  gap: 0.9rem;
  box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
  min-inline-size: 0;
}

.kpi-stat-card:hover {
  transform: translateY(-2px);
  border-color: #fecdd3;
  box-shadow: 0 8px 22px rgba(15, 23, 42, 0.07);
}

.kpi-icon-box {
  width: 46px;
  height: 46px;
  border-radius: 13px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.2rem;
  flex-shrink: 0;
}

.kpi-icon-amber {
  background: #fef3c7;
  color: #d97706;
}

.kpi-icon-rose {
  background: #ffe4e6;
  color: #e11d48;
}

.kpi-icon-emerald {
  background: #dcfce7;
  color: #059669;
}

.kpi-icon-violet {
  background: #f3e8ff;
  color: #7c3aed;
}

.kpi-body {
  min-inline-size: 0;
  flex: 1;
}

.kpi-value {
  font-size: clamp(1.1rem, 0.95rem + 0.5vw, 1.35rem);
  font-weight: 800;
  color: #0f172a;
  line-height: 1.2;
}

.kpi-unit {
  font-size: 0.78rem;
  font-weight: 700;
  color: #64748b;
}

.kpi-label {
  font-size: 0.78rem;
  font-weight: 600;
  color: #64748b;
  margin-top: 2px;
  line-height: 1.3;
}

/* 2-Column Responsive Cards Grid (Addresses & Affiliated Stores) */
.cp-cards-grid-2 {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.9rem;
}

.cp-grid-card-wrap {
  min-inline-size: 0;
}

.google-otp-avatar {
  display: block;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  object-fit: cover;
  border: 2px solid #e2e8f0;
  flex-shrink: 0;
}

.google-otp-avatar-fallback {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  background: #fee2e2;
  color: #be123c;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1rem;
  flex-shrink: 0;
}

@media (max-width: 960px) and (min-width: 768px) {
  .kpi-stat-card {
    flex-direction: column;
    text-align: center;
    padding: 0.9rem 0.65rem;
    gap: 0.55rem;
  }
}

@media (max-width: 767px) {
  .stats-kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .cp-cards-grid-2 {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 340px) {
  .stats-kpi-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* Tabs */
.tab-btn {
  background: transparent;
  border: none;
  font-size: 0.92rem;
  font-weight: 700;
  color: #64748b;
  padding: 10px 18px;
  border-radius: 10px;
  cursor: pointer;
  transition: all 0.2s ease;
}

.tab-btn:hover {
  background: #f1f5f9;
  color: #0f172a;
}

.tab-btn.active {
  background: #fff1f2;
  color: #be123c;
}

/* Store choice card in Dashboard */
.store-choice-card {
  transition: all 0.2s ease;
}

.store-choice-card:hover {
  border-color: #cbd5e1;
}

.store-choice-card.selected {
  border-color: #be123c !important;
  background: #fff1f2 !important;
}

.guest-crown-bubble {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: #fef3c7;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #fde68a;
  box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
}

/* ======================================================== */
/* 1. BENEFITS HIGHLIGHT GRID (1 ROW ON DESKTOP, STACK ON HP)*/
/* ======================================================== */
.benefits-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1rem;
  margin-bottom: 2rem;
}

@media (min-width: 768px) {
  .benefits-grid {
    grid-template-columns: repeat(3, 1fr);
    gap: 1.25rem;
  }
}

.benefit-card {
  background: #ffffff;
  border: 1.5px solid #f1f5f9;
  border-radius: 18px;
  padding: 1.5rem 1.25rem;
  text-align: center;
  box-shadow: 0 4px 18px rgba(0, 0, 0, 0.03);
  transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
  display: flex;
  flex-direction: column;
  align-items: center;
}

.benefit-card:hover {
  transform: translateY(-3px);
  border-color: #fecdd3;
  box-shadow: 0 10px 25px rgba(225, 29, 72, 0.08);
}

.benefit-icon-bubble {
  width: 56px;
  height: 56px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.9rem;
}

.bg-amber-soft { background: #fef3c7; color: #d97706; }
.bg-rose-soft { background: #ffe4e6; color: #e11d48; }
.bg-blue-soft { background: #e0f2fe; color: #0284c7; }

.benefit-title {
  font-weight: 800;
  font-size: 1.05rem;
  color: #0f172a;
  margin-bottom: 0.35rem;
}

.benefit-desc {
  font-size: 0.84rem;
  color: #64748b;
  margin: 0;
  line-height: 1.45;
}

/* ======================================================== */
/* 2. MODERN AUTH CARD & SEGMENTED TABS                    */
/* ======================================================== */
.auth-card-modern {
  background: #ffffff;
  border-radius: 22px;
  padding: 2.25rem 2.25rem;
  border: 1.5px solid #f1f5f9;
  box-shadow: 0 12px 35px rgba(0, 0, 0, 0.05);
}

.auth-segmented-tabs {
  background: #f1f5f9;
  padding: 6px;
  border-radius: 14px;
  display: flex;
  gap: 6px;
}

.segmented-tab-btn {
  flex: 1;
  padding: 0.85rem 1rem;
  border: none;
  background: transparent;
  color: #64748b;
  font-weight: 700;
  font-size: 0.94rem;
  border-radius: 10px;
  cursor: pointer;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  display: flex;
  align-items: center;
  justify-content: center;
}

.segmented-tab-btn:hover {
  color: #0f172a;
}

.segmented-tab-btn.active {
  background: #ffffff;
  color: #be123c;
  font-weight: 800;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
}

/* ======================================================== */
/* 3. MODERN FORM INPUTS, LABELS & WRAPPERS                */
/* ======================================================== */
.form-row-2 {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1rem;
}

@media (min-width: 640px) {
  .form-row-2 {
    grid-template-columns: 1fr 1fr;
  }
}

.input-group-modern {
  display: flex;
  flex-direction: column;
}

.modern-label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 0.86rem;
  font-weight: 700;
  color: #334155;
  margin-bottom: 0.45rem;
}

.modern-field-wrapper {
  position: relative;
  display: flex;
  align-items: center;
  width: 100%;
}

.field-icon {
  position: absolute;
  left: 1.1rem;
  color: #94a3b8;
  font-size: 1.05rem;
  pointer-events: none;
  transition: color 0.2s ease;
  z-index: 2;
}

.modern-input {
  width: 100%;
  padding: 0.85rem 1.1rem 0.85rem 2.85rem;
  font-size: 0.95rem;
  font-family: inherit;
  font-weight: 500;
  color: #0f172a;
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  outline: none;
  transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
}

.modern-input::placeholder {
  color: #94a3b8;
  font-weight: 400;
}

.modern-input:focus {
  background: #ffffff;
  border-color: #e11d48;
  box-shadow: 0 0 0 4px rgba(225, 29, 72, 0.12);
}

.modern-field-wrapper:focus-within .field-icon {
  color: #e11d48;
}

.modern-input.has-toggle {
  padding-right: 2.85rem;
}

.field-toggle-btn {
  position: absolute;
  right: 0.85rem;
  background: transparent;
  border: none;
  color: #94a3b8;
  cursor: pointer;
  padding: 6px;
  font-size: 1rem;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  transition: color 0.2s;
  z-index: 2;
}

.field-toggle-btn:hover {
  color: #0f172a;
}

.textarea-wrapper {
  align-items: flex-start;
}

.textarea-icon {
  top: 1rem;
}

.modern-textarea {
  min-height: 85px;
  resize: vertical;
  line-height: 1.5;
}

.modern-input.is-disabled {
  background: #f1f5f9;
  color: #64748b;
  cursor: not-allowed;
}

.verified-badge-pill {
  position: absolute;
  right: 0.85rem;
  background: #dcfce7;
  color: #15803d;
  font-size: 0.76rem;
  font-weight: 700;
  padding: 4px 10px;
  border-radius: 20px;
  pointer-events: none;
}

/* Chrome autofill background cleanup */
.modern-input:-webkit-autofill,
.modern-input:-webkit-autofill:hover, 
.modern-input:-webkit-autofill:focus {
  -webkit-box-shadow: 0 0 0px 1000px #ffffff inset !important;
  -webkit-text-fill-color: #0f172a !important;
  transition: background-color 5000s ease-in-out 0s;
}

/* ======================================================== */
/* 4. GENDER PILL SELECTOR                                  */
/* ======================================================== */
.gender-pill-group {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
  height: 48px;
}

.gender-pill {
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font-size: 0.92rem;
  font-weight: 600;
  color: #64748b;
  cursor: pointer;
  transition: all 0.2s ease;
  user-select: none;
}

.gender-pill:hover {
  border-color: #cbd5e1;
  background: #ffffff;
}

.gender-pill.active {
  border-color: #e11d48;
  background: #fff1f2;
  color: #be123c;
  font-weight: 800;
  box-shadow: 0 2px 8px rgba(225, 29, 72, 0.15);
}

/* ======================================================== */
/* 5. STORE MULTI-SELECTION LIST                           */
/* ======================================================== */
.modern-store-selection-box {
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
  border-radius: 14px;
  padding: 0.6rem;
  max-height: 150px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.store-select-item {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 8px 12px;
  border-radius: 10px;
  background: #ffffff;
  border: 1px solid transparent;
  cursor: pointer;
  transition: all 0.15s ease;
}

.store-select-item:hover {
  border-color: #e2e8f0;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
}

.store-select-item.selected {
  background: #fff1f2;
  border-color: #fecdd3;
}

.modern-checkbox {
  width: 19px;
  height: 19px;
  margin-top: 3px;
  accent-color: #e11d48;
  cursor: pointer;
}

.store-item-info {
  flex: 1;
}

.store-item-name {
  font-size: 0.88rem;
  color: #0f172a;
}

.store-item-code {
  font-size: 0.74rem;
  font-family: var(--font-mono, monospace);
  background: #f1f5f9;
  color: #475569;
  padding: 2px 6px;
  border-radius: 6px;
}

.store-item-address {
  font-size: 0.78rem;
  color: #64748b;
  margin: 0;
  line-height: 1.35;
}

/* ======================================================== */
/* 6. MODERN SUBMIT BUTTONS & ALERTS                       */
/* ======================================================== */
.btn-modern-submit {
  width: 100%;
  padding: 0.92rem 1.5rem;
  font-size: 1rem;
  font-weight: 800;
  color: white;
  background: linear-gradient(135deg, #e11d48 0%, #be123c 100%);
  border: none;
  border-radius: 14px;
  cursor: pointer;
  box-shadow: 0 4px 16px rgba(225, 29, 72, 0.3);
  transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
}

.btn-modern-submit:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(225, 29, 72, 0.4);
  background: linear-gradient(135deg, #be123c 0%, #9f1239 100%);
}

.btn-modern-submit:disabled {
  opacity: 0.75;
  cursor: not-allowed;
  transform: none;
}

.btn-submit-gold {
  background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
  box-shadow: 0 4px 16px rgba(217, 119, 6, 0.3);
}

.btn-submit-gold:hover:not(:disabled) {
  background: linear-gradient(135deg, #b45309 0%, #92400e 100%);
  box-shadow: 0 8px 24px rgba(217, 119, 6, 0.4);
}

.btn-resend-link {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  color: #475569;
  padding: 6px 14px;
  border-radius: 8px;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.btn-resend-link:hover {
  background: #f1f5f9;
  color: #0f172a;
}

.modern-alert {
  padding: 0.85rem 1.1rem;
  border-radius: 12px;
  display: flex;
  align-items: center;
  gap: 12px;
  font-size: 0.88rem;
}

.alert-error {
  background: #fff1f2;
  border: 1px solid #fecdd3;
  color: #be123c;
}

.alert-icon {
  font-size: 1.1rem;
  flex-shrink: 0;
}

.alert-text {
  flex: 1;
  font-weight: 600;
}

.success-icon-bubble {
  width: 68px;
  height: 68px;
  border-radius: 50%;
  background: #dcfce7;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #86efac;
}

.cp-addr-top-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.75rem;
  margin-bottom: 0.85rem;
}

@media (max-width: 720px) {
  .cp-addr-top-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

.cp-field {
  min-inline-size: 0;
}

.cp-input {
  width: 100%;
  box-sizing: border-box;
  min-height: 44px;
  padding: 0.55rem 0.8rem;
  border: 1.5px solid #cbd5e1;
  border-radius: 10px;
  background: #ffffff;
  font-size: max(0.92rem, 15px);
  color: #0f172a;
  outline: none;
  transition: border-color 0.18s ease, box-shadow 0.18s ease;
}

.cp-input:focus {
  border-color: #e11d48;
  box-shadow: 0 0 0 3px rgba(225, 29, 72, 0.12);
}

/* ======================================================== */
/* 7. FORGOT PASSWORD OTP FLOW STYLES                       */
/* ======================================================== */
.forgot-link-btn {
  background: none;
  border: none;
  padding: 2px 4px;
  font-size: 0.84rem;
  font-weight: 700;
  color: #be123c;
  cursor: pointer;
  border-radius: 6px;
  transition: color 0.18s ease, background-color 0.18s ease;
}

.forgot-link-btn:hover {
  color: #881337;
  text-decoration: underline;
}

.forgot-link-btn:focus-visible,
.btn-back-login:focus-visible,
.btn-change-email:focus-visible,
.field-toggle-btn:focus-visible {
  outline: 2px solid #be123c;
  outline-offset: 2px;
}

.btn-back-login {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #f1f5f9;
  border: 1px solid #e2e8f0;
  color: #334155;
  padding: 0.5rem 0.9rem;
  min-height: 40px;
  border-radius: 10px;
  font-size: 0.85rem;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 0.18s ease, color 0.18s ease;
}

.btn-back-login:hover {
  background: #e2e8f0;
  color: #0f172a;
}

.forgot-step-pill {
  font-size: 0.78rem;
  font-weight: 700;
  color: #be123c;
  background: #fff1f2;
  border: 1px solid #fecdd3;
  padding: 4px 12px;
  border-radius: 999px;
}

.forgot-icon-bubble {
  width: 56px;
  height: 56px;
  border-radius: 16px;
  background: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%);
  color: #be123c;
  border: 1.5px solid #fecdd3;
  display: flex;
  align-items: center;
  justify-content: center;
}

.forgot-heading-focus:focus {
  outline: none;
}

.forgot-stepper {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
}

.stepper-item {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  padding: 0.55rem 0.65rem;
  border-radius: 12px;
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
  color: #64748b;
  font-size: 0.8rem;
  font-weight: 700;
}

.stepper-item.is-active {
  background: #fff1f2;
  border-color: #fda4af;
  color: #be123c;
}

.stepper-item.is-done {
  background: #ecfdf5;
  border-color: #a7f3d0;
  color: #047857;
}

.stepper-num {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: #e2e8f0;
  color: #475569;
  font-size: 0.72rem;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.stepper-item.is-active .stepper-num {
  background: #be123c;
  color: #ffffff;
}

.stepper-item.is-done .stepper-num {
  background: #10b981;
  color: #ffffff;
}

.forgot-email-chip {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
}

.btn-change-email {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  color: #be123c;
  font-size: 0.8rem;
  font-weight: 700;
  padding: 0.45rem 0.8rem;
  min-height: 36px;
  border-radius: 8px;
  cursor: pointer;
  flex-shrink: 0;
}

.btn-change-email:hover {
  background: #fff1f2;
  border-color: #fda4af;
}

.field-hint-above {
  display: block;
  font-size: 0.8rem;
  color: #64748b;
  margin-bottom: 0.4rem;
  line-height: 1.35;
}

.modern-input-accessible {
  font-size: max(1rem, 1em);
  min-height: 48px;
}

.modern-input-accessible:is(:user-invalid, .is-field-invalid) {
  border-color: #dc2626;
  background-color: #fef2f2;
}

.modern-input-accessible:user-valid {
  border-color: #16a34a;
}

.otp-single-input {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 1.35rem;
  font-weight: 800;
  letter-spacing: 0.45em;
  text-align: center;
  padding-inline-end: 1.1rem;
}

.field-error-inline {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 0.35rem;
  font-size: 0.82rem;
  font-weight: 600;
  color: #dc2626;
}

.alert-info-modern {
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  color: #1d4ed8;
}

.alert-success-modern {
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  color: #047857;
}

.visually-hidden:where(:not(:focus-within, :active)) {
  position: absolute !important;
  clip-path: inset(50%) !important;
  overflow: hidden !important;
  width: 1px !important;
  height: 1px !important;
  margin: -1px !important;
  padding: 0 !important;
  border: 0 !important;
  white-space: nowrap !important;
}

@media (max-width: 576px) {
  .stepper-label {
    font-size: 0.72rem;
  }
}

@media (max-width: 768px) {
  .auth-card-modern {
    padding: 1.35rem 1.15rem;
  }
  .membership-vip-card {
    padding: 1.25rem;
  }
  .vip-avatar {
    width: 52px;
    height: 52px;
    border-radius: 14px;
  }
  .vip-actions-group {
    width: 100%;
  }
  .vip-btn-primary,
  .vip-btn-ghost {
    flex: 1 1 auto;
  }
  .kpi-stat-card {
    padding: 0.85rem 0.9rem;
    gap: 0.7rem;
  }
  .kpi-icon-box {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    font-size: 1rem;
  }
  .tab-btn {
    width: 100%;
    text-align: left;
  }
}
</style>
