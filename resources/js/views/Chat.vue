<script setup>
import { ref, onMounted, watch, nextTick } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const props = defineProps({
  orderId: {
    type: [String, Number],
    default: ''
  }
});

const route = useRoute();
const toast = useToast();

const messages = ref([]);
const newMessage = ref('');
const loading = ref(false);
const sending = ref(false);
const chatContainer = ref(null);
const currentUserId = ref(null);
const currentUserRole = ref(null);
const ordersForChat = ref([]); // For admin's or consumer's list of chats

const internalOrderId = ref(props.orderId || route.query.orderId);

// NEW: resolve channel based on role (admin defaults to consumer in this standalone view)
const getChannelParam = () => {
  const role = String(currentUserRole.value || '').toLowerCase();
  if (role === 'rider') return 'rider';
  // default for admin/consumer
  return 'consumer';
};

const setAuthHeader = () => {
  const token = localStorage.getItem('token');
  axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'; // Ensure JSON response
  if (token) {
    axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
  }
};

const fetchOrdersForChat = async () => {
  try {
    setAuthHeader();
    // Fetch all orders that have a refund status to populate the chat list for admin
    const res = await axios.get(`https://mushroom.on-forge.com/api/admin/refunds?status=all`);
    ordersForChat.value = res.data;
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load chat list.', life: 3000 });
  }
};

const fetchConsumerOrdersForChat = async () => {
  try {
    setAuthHeader();
    const res = await axios.get(`https://mushroom.on-forge.com/api/consumer/orders`);
    // Filter for orders that have a refund request
    ordersForChat.value = res.data.filter(order => order.refund_status);
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load your orders for chat.', life: 3000 });
  }
};

// NEW: track last seen message per order
const lastSeenByOrder = ref({});

const fetchMessages = async () => {
  if (!internalOrderId.value) return;
  loading.value = true;
  try {
    setAuthHeader();
    const res = await axios.get(`https://mushroom.on-forge.com/api/orders/${internalOrderId.value}/chat`, {
      params: { channel: getChannelParam() }
    });
    const list = Array.isArray(res.data) ? res.data : [];
    messages.value = list;
    scrollToBottom();

    // NEW: receiver-side detection
    const latest = list[list.length - 1];
    const orderId = internalOrderId.value;
    const lastSeen = Number(lastSeenByOrder.value[orderId] || 0);
    const latestId = Number(latest?.id || 0);

    if (latest && latestId > lastSeen && latest.user_id !== currentUserId.value) {
      // update last seen, then notify receiver event
      lastSeenByOrder.value[orderId] = latestId;
      try { window.dispatchEvent(new CustomEvent('chat-received', { detail: { orderId } })); } catch {}
    } else if (latestId > lastSeen) {
      // update last seen even if it's our own message (no badge)
      lastSeenByOrder.value[orderId] = latestId;
    }
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load messages.', life: 3000 });
  } finally {
    loading.value = false;
  }
};

const sendMessage = async () => {
  if (!newMessage.value.trim() || !internalOrderId.value) return;
  sending.value = true;
  try {
    setAuthHeader();
    const res = await axios.post(`https://mushroom.on-forge.com/api/orders/${internalOrderId.value}/chat`, {
      message: newMessage.value,
      channel: getChannelParam()
    });
    messages.value.push(res.data);
    newMessage.value = '';
    scrollToBottom();

    // CHANGED: do not emit sender-side badge increment
    // (receiver increments via fetchMessages)
    // ensure last seen moves forward for our own message to avoid false positives later
    const latestId = Number(res.data?.id || 0);
    if (latestId) lastSeenByOrder.value[internalOrderId.value] = latestId;
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to send message.', life: 3000 });
  } finally {
    sending.value = false;
  }
};

const scrollToBottom = () => {
  nextTick(() => {
    if (chatContainer.value) {
      chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
    }
  });
};

const selectOrder = (orderId) => {
  internalOrderId.value = orderId;
  // Update URL without reloading the page for better UX
  const newUrl = new URL(window.location);
  newUrl.searchParams.set('orderId', orderId);
  window.history.pushState({ path: newUrl.href }, '', newUrl.href);
  fetchMessages();
};

watch(() => route.query.orderId, (newOrderId) => {
  internalOrderId.value = newOrderId;
  if (newOrderId) {
    fetchMessages();
  } else {
    messages.value = [];
  }
});

onMounted(() => {
  const userRaw = localStorage.getItem('user');
  if (userRaw) {
    const user = JSON.parse(userRaw);
    currentUserId.value = user.id;
    currentUserRole.value = user.role;
  }
  if (['admin', 'superadmin'].includes(currentUserRole.value)) {
    fetchOrdersForChat();
  } else {
    // Consumer will also fetch their list of chats
    fetchConsumerOrdersForChat();
  }
  if (internalOrderId.value) {
    fetchMessages();
  }
  // NEW: mark chat opened to reset badge
  try { window.dispatchEvent(new CustomEvent('chat-opened')); } catch {}
});
</script>

<template>
  <div class="p-4 md:p-6 max-w-7xl mx-auto">
    <!-- Unified 2-Column View for All Users -->
    <div class="bg-white rounded-lg shadow-md flex" style="height: 80vh;">
      <!-- Left Column: Chat List -->
      <div class="w-1/3 border-r flex flex-col">
        <div class="p-4 border-b">
          <h2 class="text-xl font-bold text-gray-800">Conversations</h2>
        </div>
        <div class="flex-1 overflow-y-auto">
          <div
            v-for="order in ordersForChat"
            :key="order.id"
            @click="selectOrder(order.id)"
            class="p-4 border-b cursor-pointer hover:bg-gray-50"
            :class="{ 'bg-blue-100': internalOrderId == order.id }"
          >
            <p class="font-semibold">Order #{{ order.id }}</p>
            <p v-if="['admin', 'superadmin'].includes(currentUserRole)" class="text-sm text-gray-600">
              {{ order.consumer_name }}
            </p>
            <p class="text-xs text-gray-500 truncate">
              <span v-if="order.refund_status">Status: {{ order.refund_status }}</span>
              <span v-else>Reason: {{ order.refund_reason }}</span>
            </p>
          </div>
          <div v-if="!ordersForChat.length" class="p-4 text-center text-gray-500">
            No active chats.
          </div>
        </div>
      </div>

      <!-- Right Column: Chat Window -->
      <div class="w-2/3 flex flex-col">
        <div class="p-4 border-b">
          <h2 class="text-xl font-bold text-gray-800">
            Chat
            <span v-if="internalOrderId" class="text-gray-600 font-normal">for Order #{{ internalOrderId }}</span>
          </h2>
          <p v-if="!internalOrderId" class="text-sm text-gray-500">Select a conversation from the left.</p>
        </div>

        <div v-if="loading" class="flex-1 flex items-center justify-center">
          <p>Loading messages...</p>
        </div>

        <div v-else-if="!internalOrderId" class="flex-1 flex items-center justify-center">
          <p class="text-gray-500">No conversation selected.</p>
        </div>

        <div v-else ref="chatContainer" class="flex-1 p-4 overflow-y-auto space-y-4">
          <div v-for="msg in messages" :key="msg.id" class="flex" :class="msg.user_id === currentUserId ? 'justify-end' : 'justify-start'">
            <div class="max-w-xs md:max-w-md p-3 rounded-lg" :class="msg.user_id === currentUserId ? 'bg-blue-500 text-white' : 'bg-gray-200 text-gray-800'">
              <p class="font-bold text-sm">{{ msg.user_name }}</p>
              <p class="text-sm">{{ msg.message }}</p>
              <p class="text-xs mt-1 opacity-75 text-right">{{ new Date(msg.created_at).toLocaleTimeString() }}</p>
            </div>
          </div>
          <div v-if="!messages.length" class="text-center text-gray-400">
            No messages yet. Start the conversation!
          </div>
        </div>

        <div v-if="internalOrderId" class="p-4 border-t">
          <div class="flex gap-2">
            <input
              v-model="newMessage"
              @keyup.enter="sendMessage"
              :disabled="sending"
              type="text"
              placeholder="Type your message..."
              class="flex-1 p-2 border rounded-md focus:ring-blue-500 focus:border-blue-500"
            />
            <button
              @click="sendMessage"
              :disabled="sending || !newMessage.trim()"
              class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 disabled:bg-blue-300"
            >
              {{ sending ? '...' : 'Send' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
