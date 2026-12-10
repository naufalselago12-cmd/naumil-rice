<template>
  <div class="app-layout">
    <!-- Top Navigation Bar -->
    <header class="header-glass">
      <div class="container nav-container">
        <Link href="/" class="brand-logo">
          <div class="brand-icon">
            <i class="fa-solid fa-bowl-rice"></i>
          </div>
          <div>
            <span class="brand-name">Naumil Store</span>
            <span class="brand-sub">KULINER NUSANTARA & OPEN PO</span>
          </div>
        </Link>

        <nav class="nav-links">
          <Link href="/" :class="['nav-link', isActive('/') ? 'active' : '']">
            <i class="fa-solid fa-store"></i> Cabang Toko
          </Link>
          <Link href="/trace" :class="['nav-link', isActive('/trace') ? 'active' : '']">
            <i class="fa-solid fa-radar"></i> Lacak Pesanan
          </Link>
          <Link href="/customer/profile" :class="['nav-link', isActive('/customer/profile') ? 'active' : '']">
            <i class="fa-solid fa-crown text-warning"></i> Pelanggan Setia
          </Link>
        </nav>

        <div class="nav-actions">
          <!-- Customer Loyalty Member State -->
          <template v-if="customerLoggedIn && customerData">
            <Link href="/customer/profile" class="btn-loyalty-member" title="Kunjungi Profil Pelanggan Setia">
              <div class="loyalty-icon-badge">
                <i class="fa-solid fa-crown text-warning"></i>
              </div>
              <div class="loyalty-text-box d-none-mobile">
                <span class="loyalty-name">{{ customerData.name }}</span>
                <span class="loyalty-points-badge font-mono">
                  <i class="fa-solid fa-coins text-warning me-1"></i>{{ customerData.loyalty_points || 0 }} Pts
                </span>
              </div>
            </Link>

            <button type="button" class="btn-logout" @click="handleCustomerLogout" title="Keluar Akun">
              <i class="fa-solid fa-right-from-bracket"></i>
            </button>

            <!-- Storefront KiriminAja Notification Bell & Dropdown -->
            <div class="nav-notif-wrapper" ref="notifDropdownRef">
              <button
                type="button"
                class="btn-nav-notif"
                @click="toggleNotifDropdown"
                title="Notifikasi Pengiriman KiriminAja"
              >
                <i class="fa-solid fa-bell"></i>
                <span v-if="customerUnreadCount > 0" class="nav-notif-badge font-mono">
                  {{ customerUnreadCount > 99 ? '99+' : customerUnreadCount }}
                </span>
              </button>

              <div v-if="showNotifDropdown" class="notif-dropdown-panel shadow-lg">
                <div class="notif-dropdown-head">
                  <div class="fw-bold small text-dark">
                    <i class="fa-solid fa-truck-fast text-primary me-1"></i>
                    Notifikasi KiriminAja
                  </div>
                  <div class="d-flex align-items-center gap-2">
                    <button
                      v-if="pushPermissionState === 'prompt' || pushPermissionState === 'optedout'"
                      type="button"
                      class="btn btn-primary btn-xs-notif"
                      @click="enableCustomerPush"
                    >
                      <i class="fa-solid fa-bell me-1"></i>Aktifkan Push
                    </button>
                    <button
                      v-if="customerUnreadCount > 0"
                      type="button"
                      class="btn-link-notif"
                      @click="markAllCustomerNotifRead"
                    >
                      Tandai dibaca
                    </button>
                  </div>
                </div>

                <div class="notif-dropdown-body">
                  <div v-if="customerNotifications.length === 0" class="notif-empty">
                    <i class="fa-solid fa-bell-slash mb-1"></i>
                    <div>Belum ada notifikasi pengiriman KiriminAja.</div>
                  </div>
                  <a
                    v-for="item in customerNotifications"
                    :key="item.id"
                    :href="item.trace_url || '/customer/profile'"
                    class="notif-dropdown-item"
                    :class="{ 'is-unread': !item.is_read }"
                    @click="markCustomerNotifRead(item)"
                  >
                    <div class="notif-item-ico">
                      <i class="fa-solid fa-truck-fast"></i>
                    </div>
                    <div class="notif-item-body">
                      <div class="notif-item-title">{{ item.title }}</div>
                      <div class="notif-item-text">{{ item.body }}</div>
                      <div class="notif-item-time">{{ item.created_human }}</div>
                    </div>
                  </a>
                </div>
              </div>
            </div>
          </template>

          <!-- Guest State: Tombol Masuk/Daftar Pelanggan dihilangkan; link Pelanggan Setia tersedia di navigasi & footer -->

          <!-- Elegant Cart Button with Logo & Badge in Top Right -->
          <div class="nav-cart-wrapper">
            <button type="button" class="btn-nav-cart" @click="handleNavCartClick" title="Lihat Keranjang Belanja">
              <div class="nav-cart-icon-box">
                <i class="fa-solid fa-basket-shopping"></i>
                <span v-if="globalCartCount > 0" class="nav-cart-badge font-mono animate-bounce-subtle">
                  {{ globalCartCount > 99 ? '99+' : globalCartCount }}
                </span>
              </div>
              <span class="nav-cart-text d-none-mobile">
                <span class="nav-cart-label">Keranjang</span>
                <span v-if="globalCartTotal > 0" class="nav-cart-total font-mono">
                  Rp {{ formatNavPrice(globalCartTotal) }}
                </span>
                <span v-else class="text-muted" style="font-size: 0.72rem;">
                  0 Item
                </span>
              </span>
            </button>
          </div>
        </div>
      </div>
    </header>

    <!-- Global Storefront Alert: Ganti Layanan Pengiriman (by Order ID) -->
    <div v-if="shippingChangeAlert" class="shipping-change-global-banner">
      <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-danger text-white font-mono px-2 py-1">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            {{ shippingChangeAlert.mode === 'topup' ? 'Kekurangan Ongkir' : 'Ganti Kurir Diperlukan' }}
          </span>
          <span class="small text-dark">
            <strong>Order #{{ shippingChangeAlert.order_number }}</strong> —
            <template v-if="shippingChangeAlert.mode === 'topup'">
              Silakan lunasi selisih ongkir sebesar <strong>Rp {{ formatNavPrice(shippingChangeAlert.topupAmount) }}</strong> agar kurir dapat segera dipickup.
            </template>
            <template v-else>
              Layanan <strong>{{ shippingChangeAlert.failedLabel }}</strong> tidak ditemukan. Silakan pilih layanan pengiriman pengganti.
            </template>
          </span>
        </div>
        <div class="d-flex align-items-center gap-2">
          <Link
            :href="'/trace/' + shippingChangeAlert.order_number + '?action=change-shipping'"
            class="btn btn-danger btn-sm fw-bold px-3 shadow-sm text-decoration-none"
          >
            <i class="fa-solid fa-truck-fast me-1"></i>
            {{ shippingChangeAlert.mode === 'topup' ? 'Bayar Kekurangan Ongkir' : 'Ganti Layanan Kurir' }}
          </Link>
        </div>
      </div>
    </div>

    <!-- Floating Storefront KiriminAja Status Toasts -->
    <div v-if="customerToasts.length > 0" class="sf-toast-host" aria-live="polite">
      <a
        v-for="toast in customerToasts"
        :key="toast.id"
        :href="toast.trace_url || '/customer/profile'"
        class="sf-toast-card"
        @click="markCustomerNotifRead(toast)"
      >
        <div class="sf-toast-ico">
          <i class="fa-solid fa-truck-fast"></i>
        </div>
        <div class="sf-toast-content">
          <div class="sf-toast-title">{{ toast.title }}</div>
          <div class="sf-toast-body">{{ toast.body }}</div>
        </div>
        <button type="button" class="sf-toast-close" @click.prevent.stop="dismissToast(toast.id)">&times;</button>
      </a>
    </div>

    <!-- Main View Content -->
    <main class="main-content">
      <slot />
    </main>

    <!-- Modern App Footer -->
    <footer class="app-footer">
      <div class="container footer-content">
        <div class="footer-brand">
          <div class="brand-logo mb-2">
            <div class="brand-icon">
              <i class="fa-solid fa-bowl-rice"></i>
            </div>
            <div>
              <span class="brand-name">Naumil Store</span>
              <span class="brand-sub">PRE-ORDER AUTHENTIC RICE BOWL</span>
            </div>
          </div>
          <p class="footer-desc">
            Sajian kuliner nasi aromatik dan aneka lauk istimewa nusantara dengan sistem Open Pre-Order batch teratur, diolah fresh dari dapur pilihan setiap cabang.
          </p>
        </div>

        <div class="footer-links">
          <h4 class="footer-title">Navigasi Cepat</h4>
          <ul>
            <li><Link href="/">Daftar Open PO Aktif</Link></li>
            <li><Link href="/stores">Daftar Cabang & Dapur</Link></li>
            <li><Link href="/trace">Lacak Status Pesanan (Live)</Link></li>
            <li><Link href="/customer/profile">Portal Pelanggan Setia</Link></li>
          </ul>
        </div>

        <div class="footer-contact">
          <h4 class="footer-title">Hubungi Kami</h4>
          <a href="https://wa.me/081779954574" target="_blank" class="wa-btn">
            <i class="fa-brands fa-whatsapp fs-5"></i> Customer Care WA
          </a>
        </div>
      </div>
      <div class="footer-bottom">
        <div class="container d-flex justify-content-between align-items-center">
          <p>&copy; 2026 Naumil Store. All rights reserved.</p>
        </div>
      </div>
    </footer>
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onUnmounted } from 'vue'
import { Link, usePage, router } from '@inertiajs/vue3'
import axios from 'axios'

const page = usePage()

const initialCustomer = page.props?.customer || null
const customerLoggedIn = ref(Boolean(initialCustomer && initialCustomer.id))
const customerData = ref(initialCustomer)

const isActive = (path) => {
  if (path === '/') {
    return page.url === '/'
  }
  return page.url.startsWith(path)
}

const applyNavbarCustomer = (client) => {
  if (client && client.id) {
    customerData.value = client
    customerLoggedIn.value = true
    try {
      localStorage.setItem('naumil_customer_session', JSON.stringify(client))
    } catch (e) {}
    initCustomerOneSignal(client)
    fetchCustomerNotifications(true)
  } else {
    customerLoggedIn.value = false
    customerData.value = null
    customerNotifications.value = []
    customerUnreadCount.value = 0
    try {
      localStorage.removeItem('naumil_customer_session')
      localStorage.removeItem('naumil_user')
    } catch (e) {}
  }
}

watch(
  () => page.props?.customer,
  (nextCustomer) => {
    if (nextCustomer && nextCustomer.id) {
      applyNavbarCustomer(nextCustomer)
    }
  }
)

const syncCustomerSession = async () => {
  // 1. Jika Inertia sudah mengirim sesi pelanggan terverifikasi dari server
  if (page.props?.customer?.id) {
    applyNavbarCustomer(page.props.customer)
  }

  // 2. Sinkronisasi dengan sesi server (memastikan poin & status verifikasi selalu aktual)
  try {
    const res = await axios.get('/api/v1/customer/current-session')
    if (res.data?.authenticated && res.data?.client) {
      applyNavbarCustomer(res.data.client)
    } else if (!page.props?.customer?.id) {
      applyNavbarCustomer(null)
    }
  } catch (e) {}
}

const handleCustomerUpdatedEvent = (e) => {
  if (e?.detail && e.detail.id) {
    applyNavbarCustomer(e.detail)
  } else {
    applyNavbarCustomer(null)
  }
}

const handleCustomerLogout = async () => {
  if (!confirm('Apakah Anda yakin ingin keluar dari akun Pelanggan Setia?')) return

  try {
    await axios.post('/api/v1/customer/logout')
  } catch (e) {}

  logoutCustomerOneSignal()
  localStorage.removeItem('naumil_customer_session')
  localStorage.removeItem('naumil_user')
  customerLoggedIn.value = false
  customerData.value = null
  customerNotifications.value = []
  customerUnreadCount.value = 0
  router.visit('/')
}

// ==========================================
// STOREFRONT KIRIMINAJA PUSH & TOAST NOTIFICATIONS
// ==========================================
const customerNotifications = ref([])
const customerUnreadCount = ref(0)
const customerLatestNotifId = ref(0)
const showNotifDropdown = ref(false)
const notifDropdownRef = ref(null)
const customerToasts = ref([])
const pushPermissionState = ref('unknown')
let customerNotifTimer = null
let oneSignalInstance = null
let oneSignalInitialized = false
const shownToastIds = new Set()

const pushToast = (item) => {
  if (!item || shownToastIds.has(item.id)) return
  shownToastIds.add(item.id)
  customerToasts.value.unshift(item)
  if (customerToasts.value.length > 4) {
    customerToasts.value = customerToasts.value.slice(0, 4)
  }
  setTimeout(() => dismissToast(item.id), 9000)
}

const dismissToast = (id) => {
  customerToasts.value = customerToasts.value.filter(t => t.id !== id)
}

const fetchCustomerNotifications = async (initialLoad = false) => {
  if (!customerLoggedIn.value) return
  try {
    const params = initialLoad
      ? { limit: 20 }
      : { after_id: customerLatestNotifId.value, limit: 30 }
    const res = await axios.get('/api/v1/customer/notifications', { params })
    if (!res.data?.authenticated) return

    customerUnreadCount.value = Number(res.data.unread_count || 0)
    const incoming = Array.isArray(res.data.items) ? res.data.items : []

    if (initialLoad) {
      customerNotifications.value = incoming
      customerLatestNotifId.value = Number(res.data.latest_id || 0)
      incoming.forEach(it => shownToastIds.add(it.id))
    } else if (incoming.length > 0) {
      customerLatestNotifId.value = Math.max(customerLatestNotifId.value, Number(res.data.latest_id || 0))
      const existingIds = new Set(customerNotifications.value.map(i => i.id))
      incoming.slice().reverse().forEach(it => {
        if (!existingIds.has(it.id)) {
          customerNotifications.value.unshift(it)
          pushToast(it)
        }
      })
      if (customerNotifications.value.length > 30) {
        customerNotifications.value = customerNotifications.value.slice(0, 30)
      }
    }
  } catch (e) {}
}

const toggleNotifDropdown = () => {
  showNotifDropdown.value = !showNotifDropdown.value
  if (showNotifDropdown.value) {
    fetchCustomerNotifications(customerNotifications.value.length === 0)
  }
}

const markCustomerNotifRead = async (item) => {
  if (!item || item.is_read) return
  item.is_read = true
  customerUnreadCount.value = Math.max(0, customerUnreadCount.value - 1)
  try {
    const res = await axios.post(`/api/v1/customer/notifications/${item.id}/read`)
    if (res.data?.success) {
      customerUnreadCount.value = Number(res.data.unread_count || 0)
    }
  } catch (e) {}
}

const markAllCustomerNotifRead = async () => {
  customerNotifications.value.forEach(i => { i.is_read = true })
  customerUnreadCount.value = 0
  try {
    await axios.post('/api/v1/customer/notifications/read-all')
  } catch (e) {}
}

const updatePushState = () => {
  if (typeof Notification === 'undefined') {
    pushPermissionState.value = 'unsupported'
    return
  }
  if (Notification.permission === 'denied') {
    pushPermissionState.value = 'blocked'
  } else if (Notification.permission === 'granted') {
    const optedIn = oneSignalInstance?.User?.PushSubscription?.optedIn
    pushPermissionState.value = optedIn === false ? 'optedout' : 'active'
  } else {
    pushPermissionState.value = 'prompt'
  }
}

const initCustomerOneSignal = (client) => {
  const osCfg = page.props?.onesignal
  if (!osCfg?.app_id || !client?.id) return
  const extId = `${osCfg.customer_external_id_prefix || 'naumil-customer-'}${client.id}`

  window.OneSignalDeferred = window.OneSignalDeferred || []
  window.OneSignalDeferred.push(async function (OneSignal) {
    try {
      oneSignalInstance = OneSignal
      if (!oneSignalInitialized) {
        oneSignalInitialized = true
        await OneSignal.init({
          appId: osCfg.app_id,
          serviceWorkerPath: 'OneSignalSDKWorker.js',
          serviceWorkerParam: { scope: '/' },
          allowLocalhostAsSecureOrigin: true,
          notifyButton: { enable: false },
          ...(osCfg.safari_web_id ? { safari_web_id: osCfg.safari_web_id } : {}),
        })

        OneSignal.Notifications.addEventListener('foregroundWillDisplay', () => {
          fetchCustomerNotifications(false)
        })
        OneSignal.Notifications.addEventListener('permissionChange', updatePushState)
        OneSignal.User.PushSubscription.addEventListener('change', updatePushState)
      }

      if (OneSignal.User.externalId !== extId) {
        await OneSignal.login(extId)
      }
      updatePushState()
    } catch (e) {}
  })
}

const enableCustomerPush = async () => {
  if (!oneSignalInstance) return
  try {
    await oneSignalInstance.Notifications.requestPermission()
    if (Notification.permission === 'granted' && !oneSignalInstance.User.PushSubscription.optedIn) {
      await oneSignalInstance.User.PushSubscription.optIn()
    }
    updatePushState()
  } catch (e) {}
}

const logoutCustomerOneSignal = () => {
  if (!window.OneSignalDeferred) return
  window.OneSignalDeferred.push(async function (OneSignal) {
    try {
      if (OneSignal.User.externalId) {
        await OneSignal.logout()
      }
    } catch (e) {}
  })
}

const handleOutsideNotifClick = (e) => {
  if (showNotifDropdown.value && notifDropdownRef.value && !notifDropdownRef.value.contains(e.target)) {
    showNotifDropdown.value = false
  }
}

const globalCartCount = ref(0)
const globalCartTotal = ref(0)

const formatNavPrice = (val) => {
  return new Intl.NumberFormat('id-ID').format(Math.round(val || 0))
}

const syncGlobalCart = () => {
  try {
    const raw = localStorage.getItem('naumil_customer_cart_backup')
    if (raw) {
      const items = JSON.parse(raw)
      if (Array.isArray(items)) {
        globalCartCount.value = items.reduce((acc, it) => acc + (Number(it.qty || it.quantity) || 1), 0)
        globalCartTotal.value = items.reduce((acc, it) => acc + (Number(it.subtotal) || 0), 0)
        return
      }
    }
  } catch (e) {}
  globalCartCount.value = 0
  globalCartTotal.value = 0
}

const handleNavCartClick = () => {
  // Dispatch custom event for current page to open its cart modal
  window.dispatchEvent(new CustomEvent('open-naumil-cart', {
    detail: { count: globalCartCount.value, total: globalCartTotal.value }
  }))

  // If on non-storefront pages (e.g. root /, trace, or customer profile)
  const path = window.location.pathname
  if (path === '/' || path.startsWith('/trace') || path.startsWith('/customer')) {
    const returnUrl = localStorage.getItem('naumil_return_store_url')
    const lastStore = localStorage.getItem('naumil_last_store_slug')
    if (returnUrl && returnUrl !== window.location.href) {
      window.location.href = returnUrl
    } else if (lastStore) {
      window.location.href = '/' + lastStore
    } else {
      window.location.href = '/'
    }
  }
}

const shippingChangeAlert = ref(null)
let shippingAlertTimer = null

const checkActiveDeliveryOrderAlert = async () => {
  try {
    const raw = localStorage.getItem('naumil_active_delivery_order')
    if (!raw) {
      shippingChangeAlert.value = null
      return
    }
    const cached = JSON.parse(raw)
    const key = cached?.order_id || cached?.order_number
    if (!key) {
      shippingChangeAlert.value = null
      return
    }

    const res = await axios.get(`/api/v1/orders/trace/${key}`)
    const order = res.data?.data?.order
    if (!order) return

    if (order.status === 'Order Ready' || order.status === 'Order Reject') {
      localStorage.removeItem('naumil_active_delivery_order')
      shippingChangeAlert.value = null
      return
    }

    const sc = order.shipping_change_request
    if (sc && sc.required) {
      const failed = sc.failed_service || {}
      const failedLabel = `${String(failed.courier || order.shipping_courier || '').toUpperCase()} — ${failed.service_name || order.shipping_service_name || '-'}`
      shippingChangeAlert.value = {
        mode: 'change',
        order_id: order.id,
        order_number: order.order_number,
        reason: sc.reason,
        failedLabel,
      }
    } else if (sc?.topup && sc.topup.required && sc.topup.status !== 'paid') {
      shippingChangeAlert.value = {
        mode: 'topup',
        order_id: order.id,
        order_number: order.order_number,
        topupAmount: sc.topup.amount || 0,
      }
    } else {
      shippingChangeAlert.value = null
    }
  } catch (e) {}
}

onMounted(() => {
  syncCustomerSession()
  syncGlobalCart()
  checkActiveDeliveryOrderAlert()
  shippingAlertTimer = setInterval(checkActiveDeliveryOrderAlert, 15000)
  customerNotifTimer = setInterval(() => fetchCustomerNotifications(false), 10000)
  document.addEventListener('click', handleOutsideNotifClick)

  // Listen to cart update events dispatched from StoreFront or Campaign
  window.addEventListener('naumil-cart-updated', (e) => {
    if (e.detail) {
      globalCartCount.value = Number(e.detail.count) || 0
      globalCartTotal.value = Number(e.detail.total) || 0
    } else {
      syncGlobalCart()
    }
  })

  window.addEventListener('naumil-customer-updated', handleCustomerUpdatedEvent)
  window.addEventListener('naumil-shipping-alert-refresh', checkActiveDeliveryOrderAlert)
})

onUnmounted(() => {
  if (shippingAlertTimer) {
    clearInterval(shippingAlertTimer)
    shippingAlertTimer = null
  }
  if (customerNotifTimer) {
    clearInterval(customerNotifTimer)
    customerNotifTimer = null
  }
  document.removeEventListener('click', handleOutsideNotifClick)
  window.removeEventListener('naumil-customer-updated', handleCustomerUpdatedEvent)
  window.removeEventListener('naumil-shipping-alert-refresh', checkActiveDeliveryOrderAlert)
})
</script>

<style scoped>
.app-layout {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
}

.shipping-change-global-banner {
  background: linear-gradient(90deg, #fff7ed 0%, #fef2f2 100%);
  border-bottom: 2px solid #f97316;
  position: sticky;
  top: 0;
  z-index: 45;
}

.nav-container {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-top: 0.85rem;
  padding-bottom: 0.85rem;
}

.brand-logo {
  display: flex;
  align-items: center;
  gap: 10px;
}

.brand-icon {
  width: 42px;
  height: 42px;
  background: linear-gradient(135deg, var(--primary) 0%, #be123c 100%);
  color: white;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.25rem;
  box-shadow: 0 4px 10px rgba(225, 29, 72, 0.3);
}

.brand-name {
  display: block;
  font-family: var(--font-display);
  font-weight: 800;
  font-size: 1.2rem;
  letter-spacing: -0.02em;
  color: var(--dark);
  line-height: 1.1;
}

.brand-sub {
  display: block;
  font-size: 0.65rem;
  font-weight: 700;
  color: var(--primary);
  letter-spacing: 0.06em;
}

.nav-links {
  display: flex;
  align-items: center;
  gap: 1.5rem;
}

.nav-link {
  font-size: 0.95rem;
  font-weight: 600;
  color: var(--text-muted);
  display: flex;
  align-items: center;
  gap: 6px;
  transition: var(--transition);
  padding: 6px 12px;
  border-radius: var(--radius-sm);
}

.nav-link:hover, .nav-link.active {
  color: var(--primary);
  background: var(--primary-light);
}

.nav-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.btn-loyalty-member {
  background: #fffbeb;
  border: 1.5px solid #fde68a;
  color: #78350f;
  padding: 4px 10px;
  border-radius: var(--radius-md);
  display: inline-flex;
  align-items: center;
  gap: 8px;
  text-decoration: none;
  transition: var(--transition);
}

.btn-loyalty-member:hover {
  background: #fef3c7;
  border-color: #f59e0b;
  transform: translateY(-1px);
}

.loyalty-icon-badge {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: #fef3c7;
  border: 1px solid #fde68a;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.85rem;
}

.loyalty-text-box {
  display: flex;
  flex-direction: column;
  line-height: 1.1;
}

.loyalty-name {
  font-size: 0.82rem;
  font-weight: 700;
  color: #1e293b;
  max-width: 130px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.loyalty-points-badge {
  font-size: 0.72rem;
  font-weight: 700;
  color: #b45309;
}

.btn-logout {
  background: transparent;
  border: 1px solid #e2e8f0;
  color: #64748b;
  width: 32px;
  height: 32px;
  border-radius: var(--radius-sm);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: var(--transition);
}

.btn-logout:hover {
  background: #fee2e2;
  color: #ef4444;
  border-color: #fca5a5;
}

.btn-loyalty-cta {
  background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
  border: 1px solid #f59e0b;
  color: #78350f;
  padding: 6px 14px;
  border-radius: var(--radius-md);
  font-size: 0.84rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  text-decoration: none;
  transition: var(--transition);
  box-shadow: 0 2px 6px rgba(245, 158, 11, 0.2);
}

.btn-loyalty-cta:hover {
  background: linear-gradient(135deg, #fde68a 0%, #fcd34d 100%);
  transform: translateY(-1px);
  color: #78350f;
}

.d-inline-mobile {
  display: none;
}

.btn-kds {
  background: #fee2e2;
  color: #b91c1c;
  border: 1px solid #fecaca;
  padding: 6px 12px;
  border-radius: var(--radius-sm);
  font-size: 0.82rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  transition: var(--transition);
}

.btn-kds:hover {
  background: #fca5a5;
  color: #7f1d1d;
}

.main-content {
  flex: 1;
}

/* Footer */
.app-footer {
  background: white;
  border-top: 1px solid var(--border);
  margin-top: 4rem;
}

.footer-content {
  padding-top: 3.5rem;
  padding-bottom: 2.5rem;
  display: grid;
  grid-template-columns: 2fr 1fr 1fr;
  gap: 2.5rem;
}

.footer-desc {
  color: var(--text-muted);
  font-size: 0.9rem;
  max-width: 420px;
  line-height: 1.6;
}

.footer-title {
  font-size: 1rem;
  font-weight: 700;
  margin-bottom: 1rem;
  color: var(--dark);
}

.footer-links ul {
  list-style: none;
}

.footer-links li {
  margin-bottom: 0.6rem;
}

.footer-links a {
  color: var(--text-muted);
  font-size: 0.88rem;
  transition: var(--transition);
}

.footer-links a:hover {
  color: var(--primary);
  padding-left: 4px;
}

.wa-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #22c55e;
  color: white;
  padding: 8px 16px;
  border-radius: var(--radius-md);
  font-weight: 600;
  font-size: 0.88rem;
  transition: var(--transition);
}

.wa-btn:hover {
  background: #16a34a;
  transform: translateY(-2px);
}

.footer-bottom {
  border-top: 1px solid var(--border);
  padding: 1.25rem 0;
  font-size: 0.82rem;
  color: var(--text-muted);
}

@media (max-width: 768px) {
  .nav-links {
    display: none;
  }
  .d-none-mobile {
    display: none;
  }
  .d-inline-mobile {
    display: inline;
  }
  .footer-content {
    grid-template-columns: 1fr;
    gap: 2rem;
  }
  .notif-dropdown-panel {
    right: -46px;
    width: min(320px, calc(100vw - 24px));
  }
}

/* Storefront Notification Bell & Dropdown */
.nav-notif-wrapper {
  position: relative;
}

.btn-nav-notif {
  position: relative;
  width: 38px;
  height: 38px;
  border-radius: 11px;
  border: 1.5px solid #e2e8f0;
  background: #ffffff;
  color: #0f172a;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.16s ease;
}

.btn-nav-notif:hover {
  border-color: #0284c7;
  color: #0284c7;
  background: #f0f9ff;
}

.nav-notif-badge {
  position: absolute;
  top: -5px;
  right: -5px;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: #ef4444;
  color: #ffffff;
  font-size: 0.65rem;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #ffffff;
}

.notif-dropdown-panel {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  width: 350px;
  max-height: 440px;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  z-index: 2050;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.notif-dropdown-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 0.75rem 0.9rem;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}

.btn-xs-notif {
  font-size: 0.7rem;
  font-weight: 700;
  padding: 0.2rem 0.55rem;
  border-radius: 8px;
}

.btn-link-notif {
  background: none;
  border: none;
  color: #0284c7;
  font-size: 0.74rem;
  font-weight: 700;
  cursor: pointer;
  padding: 0;
}

.notif-dropdown-body {
  overflow-y: auto;
  max-height: 370px;
}

.notif-empty {
  padding: 2rem 1rem;
  text-align: center;
  color: #94a3b8;
  font-size: 0.82rem;
}

.notif-dropdown-item {
  display: flex;
  gap: 0.7rem;
  align-items: flex-start;
  padding: 0.75rem 0.9rem;
  text-decoration: none;
  color: inherit;
  border-bottom: 1px solid #f1f5f9;
  transition: background 0.15s ease;
}

.notif-dropdown-item:hover {
  background: #f8fafc;
}

.notif-dropdown-item.is-unread {
  background: #f0f9ff;
}

.notif-item-ico {
  width: 32px;
  height: 32px;
  border-radius: 9px;
  background: #0284c7;
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  font-size: 0.82rem;
}

.notif-item-body {
  flex: 1;
  min-width: 0;
}

.notif-item-title {
  font-size: 0.82rem;
  font-weight: 700;
  color: #0f172a;
  line-height: 1.25;
}

.notif-item-text {
  font-size: 0.75rem;
  color: #475569;
  margin-top: 2px;
  white-space: pre-line;
}

.notif-item-time {
  font-size: 0.68rem;
  color: #94a3b8;
  margin-top: 3px;
}

/* Floating Storefront Toasts */
.sf-toast-host {
  position: fixed;
  top: 78px;
  right: 16px;
  z-index: 2100;
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: min(370px, calc(100vw - 32px));
  pointer-events: none;
}

.sf-toast-card {
  pointer-events: auto;
  display: flex;
  align-items: flex-start;
  gap: 0.7rem;
  background: #ffffff;
  border-radius: 14px;
  padding: 0.85rem 0.95rem;
  border-left: 5px solid #0284c7;
  box-shadow: 0 12px 30px rgba(15, 23, 42, 0.18);
  text-decoration: none;
  color: inherit;
  animation: sfToastIn 0.3s ease;
}

.sf-toast-ico {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: #0284c7;
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.sf-toast-content {
  flex: 1;
  min-width: 0;
}

.sf-toast-title {
  font-size: 0.84rem;
  font-weight: 800;
  color: #0f172a;
  line-height: 1.25;
}

.sf-toast-body {
  font-size: 0.76rem;
  color: #475569;
  margin-top: 2px;
  white-space: pre-line;
}

.sf-toast-close {
  background: none;
  border: none;
  color: #94a3b8;
  font-size: 1.2rem;
  line-height: 1;
  cursor: pointer;
  padding: 0 2px;
}

@keyframes sfToastIn {
  from { opacity: 0; transform: translateX(30px); }
  to { opacity: 1; transform: none; }
}
</style>
