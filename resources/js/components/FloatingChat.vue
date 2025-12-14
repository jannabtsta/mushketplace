<script setup>
import { ref, onMounted, onUnmounted, nextTick, computed, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import ScrollPanel from 'primevue/scrollpanel';
import Avatar from 'primevue/avatar';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';

const toast = useToast();

const isOpen = ref(false);
const loading = ref(false);
const sending = ref(false);

const currentUserId = ref(null);
const currentUserRole = ref(null);

const ordersForChat = ref([]);
const internalOrderId = ref(null);
// NEW: audience tab for admins
const activeChatAudience = ref('consumer'); // 'consumer' | 'rider

const messages = ref([]);
const newMessage = ref('');

// NEW: rider role guard
const isRider = computed(() => String(currentUserRole.value || '').toLowerCase() === 'rider');

// NEW: derive login state from token or user payload
const isLoggedIn = computed(() => {
  const hasToken = !!localStorage.getItem('token');
  return hasToken || !!currentUserId.value;
});

// CHANGED: rely entirely on backend channel filtering for admin tabs (no rider_id filtering here)
const ordersForChatFiltered = computed(() => {
  if (!['admin', 'superadmin'].includes(currentUserRole.value)) {
    return ordersForChat.value;
  }
  // Backend already filters by ?channel=consumer|rider
  return ordersForChat.value || [];
});

// Auth header helper
const setAuthHeader = () => {
  const token = localStorage.getItem('token');
  axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
  if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
  else delete axios.defaults.headers.common['Authorization'];
};

// Load conversations list (only orders with history)
const isAdmin = computed(() => ['admin','superadmin'].includes((currentUserRole.value||'').toLowerCase()));
// REPLACED: unified conversations fetch per channel
const fetchOrdersForChat = async (channelOverride = null) => {
  try {
    setAuthHeader();
    const ch = (isAdmin.value ? 'consumer' : (channelOverride || getChannelParam()));
    const params = { channel: ch };
    const res = await axios.get('https://mushroom.on-forge.com/api/chat/conversations', { params });
    // Only keep orders that actually belong to the requested channel audience (extra safety client-side)
    let list = Array.isArray(res.data) ? res.data : [];
    if (ch === 'rider') {
      list = list.filter(o => o.rider_id || o.rider?.id); // ensure rider assigned
    } else {
      // consumer channel: ensure consumer present
      list = list.filter(o => o.consumer_id || o.consumer || o.consumer_name);
    }
    ordersForChat.value = list;
    // Drop selection if current order not in new list
    if (internalOrderId.value && !ordersForChat.value.some(o => o.id == internalOrderId.value)) {
      internalOrderId.value = null;
      messages.value = [];
    }
  } catch (e) {
    console.error("Failed to load conversations", e);
    ordersForChat.value = [];
  }
};

// Load messages for selected order
const fetchMessages = async () => {
  if (!internalOrderId.value) return;
  loading.value = true;
  try {
    setAuthHeader();
    const params = { channel: getChannelParam() };
    const res = await axios.get(`https://mushroom.on-forge.com/api/orders/${internalOrderId.value}/chat`, { params });
    const list = Array.isArray(res.data) ? res.data : [];
    messages.value = list;
    scrollToBottom();

    // NEW: receiver-side detection
    const latest = list[list.length - 1];
    const orderId = internalOrderId.value;
    const lastSeen = Number(lastSeenByOrder.value[orderId] || 0);
    const latestId = Number(latest?.id || 0);

    if (latest && latestId > lastSeen && latest.user_id !== currentUserId.value) {
      lastSeenByOrder.value[orderId] = latestId;
      try { window.dispatchEvent(new CustomEvent('chat-received', { detail: { orderId } })); } catch {}
    } else if (latestId > lastSeen) {
      lastSeenByOrder.value[orderId] = latestId;
    }
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load messages', life: 2500 });
  } finally {
    loading.value = false;
  }
};

// Send message
const sendMessage = async () => {
  if (!newMessage.value.trim() || !internalOrderId.value) return;
  sending.value = true;
  try {
    setAuthHeader();
    const body = { message: newMessage.value.trim(), channel: getChannelParam() };
    const res = await axios.post(`https://mushroom.on-forge.com/api/orders/${internalOrderId.value}/chat`, body);
    const msg = res.data;
    messages.value.push({
      id: msg.id,
      user_id: msg.user_id,
      user_name: msg.user_name,
      role: msg.role,
      message: msg.message,
      created_at: msg.created_at
    });
    newMessage.value = '';
    scrollToBottom();

    // CHANGED: do not emit sender-side badge increment
    const latestId = Number(msg?.id || 0);
    if (latestId) lastSeenByOrder.value[internalOrderId.value] = latestId;

    if (!ordersForChat.value.find(o => o.id == internalOrderId.value)) {
      fetchOrdersForChat();
    }
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Failed to send', life: 2500 });
  } finally {
    sending.value = false;
  }
};

const scrollToBottom = () => {
  nextTick(() => {
    const el = document.querySelector('#floating-chat-scroll .p-scrollpanel-content');
    if (el) el.scrollTop = el.scrollHeight;
  });
};

const toggleOpen = async () => {
  isOpen.value = !isOpen.value;
  if (isOpen.value) {
    await fetchOrdersForChat();
    if (internalOrderId.value) fetchMessages();
  }
};

const selectOrder = (orderId) => {
  internalOrderId.value = orderId;
  fetchMessages();
};

const onOpenChat = async (evt) => {
  const detail = evt?.detail || {};
  const orderIdFromEvent = detail.orderId;
  const channelFromEvent = String(detail.channel || '').toLowerCase();
  isOpen.value = true;
  const role = (currentUserRole.value || '').toLowerCase();
  if (isAdmin.value && (channelFromEvent === 'rider' || channelFromEvent === 'consumer')) {
    activeChatAudience.value = channelFromEvent;
  }
  await fetchOrdersForChat(isAdmin.value ? activeChatAudience.value : null);
  let order = detail.order;
  const orderId = order?.id ?? orderIdFromEvent;
  if (!order && orderId) {
    order = ordersForChat.value.find(o => o.id == orderId);
    if (!order) {
      try {
        setAuthHeader();
        const res = await axios.get(`https://mushroom.on-forge.com/api/chat/orders/${orderId}`, { params: { channel: getChannelParam() } });
        order = res.data;
      } catch (e) {
        console.error('Failed to fetch order details', e);
      }
    }
  }
  if (order) {
    if (!ordersForChat.value.find(o => o.id == order.id)) ordersForChat.value.unshift(order);
    selectOrder(order.id);
  }
};

const checkUser = () => {
  try {
    const raw = localStorage.getItem('user');
    if (raw) {
      const user = JSON.parse(raw);
      currentUserId.value = user?.id ?? null;
      currentUserRole.value = user?.role ?? null;
    } else {
      currentUserId.value = null;
      currentUserRole.value = null;
    }
  } catch {
    currentUserId.value = null;
    currentUserRole.value = null;
  }
};

let userCheckInterval = null;

onMounted(() => {
  checkUser();
  // NEW: also react to token/user changes from other tabs or app flows
  window.addEventListener('storage', checkUser);
  // Fallback poll in case auth hydrates a bit later after refresh
  userCheckInterval = setInterval(checkUser, 2000);

  window.addEventListener('open-chat', onOpenChat);
});

onUnmounted(() => {
  if (userCheckInterval) clearInterval(userCheckInterval);
  window.removeEventListener('storage', checkUser);
  window.removeEventListener('open-chat', onOpenChat);
});

// NEW: resolve channel based on role/tab (hint for backend)
const getChannelParam = () => {
  const role = (currentUserRole.value || '').toLowerCase();
  if (role === 'admin' || role === 'superadmin') return 'consumer';
  if (role === 'rider') return 'rider';
  return 'consumer';
};

// NEW: when admin switches audience tab, refresh list and current messages
watch(activeChatAudience, async () => {
  if (isAdmin.value) {
    activeChatAudience.value = 'consumer';
    await fetchOrdersForChat('consumer');
    if (internalOrderId.value) fetchMessages();
  } else {
    await fetchOrdersForChat(activeChatAudience.value);
    if (internalOrderId.value) fetchMessages();
  }
});

// NEW: ensure rider defaults to 'rider' channel so admin sees messages under Rider Chats
watch(currentUserRole, (role) => {
  const r = String(role || '').toLowerCase();
  if (r === 'rider') activeChatAudience.value = 'rider';
  else if (r === 'admin' || r === 'superadmin') activeChatAudience.value = 'consumer';
}, { immediate: true });

// NEW: audience label fixed to Consumer for admin
const audienceLabel = computed(() => {
  const role = (currentUserRole.value || '').toLowerCase();
  if (role === 'admin' || role === 'superadmin') return 'Consumer';
  if (role === 'rider') return 'Rider';
  return 'Consumer';
});

// Optional: central toggle to hide tags completely (set to false to remove all tags)
const showAudienceTag = ref(true);

// NEW: track last seen message per order
const lastSeenByOrder = ref({});
</script>

<template>
  <!-- Chat Window (hidden for riders) -->
  <div 
    v-if="isOpen && isLoggedIn && !isRider" 
    class="fixed bg-white shadow-2xl rounded-lg overflow-hidden flex flex-col border border-gray-200"
    style="bottom: 6rem; right: 2rem; width: 600px; height: 70vh; max-width: 90vw; max-height: 80vh; z-index: 9999;"
  >
    <!-- Custom Header -->
    <div class="bg-blue-600 text-white px-4 py-3 flex justify-between items-center shadow-sm">
      <span class="font-bold text-lg flex items-center gap-2">
        <i class="pi pi-comments"></i> Chat
      </span>
      <Button 
        icon="pi pi-times" 
        class="p-button-rounded p-button-text text-white hover:bg-white/20 w-8 h-8" 
        @click="isOpen = false" 
      />
    </div>

    <div class="flex flex-1 overflow-hidden bg-gray-50">
      <!-- Left: Conversations -->
      <div class="w-1/3 border-r flex flex-col bg-white">
        <!-- REMOVED: Admin audience tabs (only Consumer Chats remain) -->
        <!--
        <div v-if="['admin','superadmin'].includes(currentUserRole)" class="px-3 pt-2 bg-white border-b">
          <div class="flex gap-2">
            <button ...>Consumer Chats</button>
            <button ...>Rider Chats</button>
          </div>
        </div>
        -->

        <div class="px-3 py-2 border-b text-sm font-semibold bg-gray-50 text-gray-700">
          Conversations
        </div>

        <ScrollPanel style="width:100%;height:100%;">
          <div
            v-for="o in ordersForChatFiltered"
            :key="o.id"
            class="flex items-center gap-2 px-3 py-3 border-b cursor-pointer hover:bg-gray-50 transition-colors text-sm"
            :class="{ 'bg-blue-50 border-l-4 border-l-blue-500': internalOrderId == o.id }"
            @click="selectOrder(o.id)"
          >
            <div class="min-w-0 w-full">
              <div class="font-bold text-gray-800 flex items-center gap-2">
                <span>Order #{{ o.id }}</span>
                <!-- CHANGED: Audience tag shows correct label per role/tab; easily disable via showAudienceTag -->
                <span
                  v-if="showAudienceTag"
                  class="text-[10px] px-1.5 py-0.5 rounded bg-cyan-100 text-cyan-700 border border-cyan-200"
                >
                  {{ audienceLabel }}
                </span>
              </div>
              <!-- CHANGED: show only consumer name for admin -->
              <div
                v-if="['admin','superadmin'].includes(currentUserRole)"
                class="text-xs text-gray-600 truncate"
              >
                {{ o.consumer_name || o.consumer?.name || '—' }}
              </div>
              <div class="text-xs text-gray-500 truncate mt-1">
                <span v-if="o.refund_status" :class="{'text-green-600': o.refund_status==='approved', 'text-red-600': o.refund_status==='denied'}">
                  {{ o.refund_status.toUpperCase() }}
                </span>
                <span v-else>Pending</span>
              </div>
            </div>
          </div>
          <div v-if="!ordersForChatFiltered.length" class="p-4 text-center text-gray-500 text-sm">
            No {{ activeChatAudience === 'rider' ? 'rider' : 'consumer' }} conversations found.
          </div>
        </ScrollPanel>
      </div>

      <!-- Right: Messages -->
      <div class="w-2/3 flex flex-col bg-white">
        <div v-if="!internalOrderId" class="flex-1 flex items-center justify-center text-gray-400 text-sm flex-col gap-2">
          <i class="pi pi-comments text-4xl opacity-20"></i>
          <span>Select a conversation</span>
        </div>

        <template v-else>
          <ScrollPanel id="floating-chat-scroll" style="width:100%;height:calc(100% - 60px);">
            <div class="p-4 space-y-3">
              <div
                v-for="m in messages"
                :key="m.id"
                class="flex items-end gap-2"
                :class="m.user_id === currentUserId ? 'justify-end' : 'justify-start'"
              >
                <Avatar
                  v-if="m.user_id !== currentUserId"
                  icon="pi pi-user"
                  class="bg-gray-200 text-gray-600 flex-shrink-0"
                  shape="circle"
                />
                <div
                  class="max-w-[80%] px-3 py-2 rounded-2xl text-sm shadow-sm"
                  :class="m.user_id === currentUserId ? 'bg-blue-600 text-white rounded-br-none' : 'bg-gray-100 text-gray-800 rounded-bl-none'"
                >
                  <div v-if="m.user_id !== currentUserId" class="text-[10px] font-bold mb-1 opacity-70">{{ m.user_name }}</div>
                  <div class="whitespace-pre-wrap break-words leading-relaxed">{{ m.message }}</div>
                  <div class="text-[10px] mt-1 opacity-60 text-right">
                    {{ new Date(m.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
                  </div>
                </div>
              </div>
              <div v-if="!messages.length" class="text-center text-gray-400 text-sm mt-10">No messages yet.</div>
            </div>
          </ScrollPanel>

          <!-- Composer -->
          <div class="p-3 border-t bg-gray-50">
            <div class="flex gap-2">
              <InputText
                v-model="newMessage"
                class="flex-1"
                placeholder="Type a message..."
                :disabled="sending"
                @keyup.enter="sendMessage"
              />
              <Button
                icon="pi pi-send"
                class="p-button-rounded"
                :disabled="sending || !newMessage.trim()"
                @click="sendMessage"
              />
            </div>
          </div>
        </template>
      </div>
    </div>
  </div>

  <!-- Toggle Button (hidden for riders) -->
  <Button
    v-if="isLoggedIn && !isRider"
    icon="pi pi-comments"
    class="p-button-rounded p-button-lg shadow-lg"
    style="position: fixed; bottom: 2rem; right: 2rem; z-index: 9999;"
    @click="toggleOpen"
    aria-label="Open chat"
  />
</template>
