<template>
  <div class="google-auth-block">
    <div v-if="showDivider" class="google-divider">
      <span>atau</span>
    </div>
    <button
      type="button"
      class="btn-google-oauth"
      :class="{ 'is-compact': compact }"
      @click="handleClick"
    >
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
        <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
        <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z"/>
        <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z"/>
        <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z"/>
      </svg>
      <span>{{ label }}</span>
    </button>
  </div>
</template>

<script setup>
const props = defineProps({
  label: { type: String, default: 'Masuk / Daftar dengan Google' },
  returnTo: { type: String, default: '' },
  storeId: { type: [Number, String], default: null },
  showDivider: { type: Boolean, default: true },
  compact: { type: Boolean, default: false },
})

const emit = defineEmits(['before-redirect'])

const handleClick = () => {
  emit('before-redirect')
  try {
    localStorage.removeItem('naumil_customer_session')
    localStorage.removeItem('naumil_user')
  } catch (e) {}
  const params = new URLSearchParams()
  if (props.returnTo) {
    params.set('return_to', props.returnTo)
  } else {
    params.set('return_to', window.location.pathname + window.location.search)
  }
  if (props.storeId) {
    params.set('store_id', String(props.storeId))
  }
  window.location.href = `/auth/google?${params.toString()}`
}
</script>

<style scoped>
.google-auth-block {
  width: 100%;
}

.google-divider {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin: 0.85rem 0;
  color: #94a3b8;
  font-size: 0.78rem;
  font-weight: 600;
}

.google-divider::before,
.google-divider::after {
  content: '';
  flex: 1;
  height: 1px;
  background: #e2e8f0;
}

.btn-google-oauth {
  width: 100%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.65rem;
  padding: 0.7rem 1rem;
  border-radius: 12px;
  border: 1.5px solid #cbd5e1;
  background: #ffffff;
  color: #0f172a;
  font-size: 0.9rem;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
  transition: all 0.16s ease;
}

.btn-google-oauth.is-compact {
  padding: 0.55rem 0.85rem;
  font-size: 0.84rem;
  border-radius: 10px;
}

.btn-google-oauth:hover {
  background: #f8fafc;
  border-color: #94a3b8;
  box-shadow: 0 3px 10px rgba(15, 23, 42, 0.08);
  transform: translateY(-1px);
}
</style>
