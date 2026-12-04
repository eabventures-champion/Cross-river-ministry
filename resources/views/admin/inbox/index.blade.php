<x-layouts.admin title="Inquiries & Messages">
    @php
        $activeType = in_array(request('type'), ['contact', 'consulting'], true) ? request('type') : null;
        $deleteScopeLabel = match ($activeType) {
            'contact' => 'Contact Form Messages',
            'consulting' => 'Speaking / Consulting Messages',
            default => 'Messages',
        };
        $destroyAllAction = \Illuminate\Support\Facades\Route::has('admin.inbox.destroy-all')
            ? route('admin.inbox.destroy-all')
            : url('/admin/inbox/destroy-all');
    @endphp

    <div class="space-y-6" x-data="{ showDeleteAllModal: false, confirmed: false }">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="font-display text-2xl sm:text-3xl font-light text-ink">Inquiries & Contact Submissions</h1>
                <p class="text-xs text-slate">Submissions from the general contact form and consulting/speaking requests.</p>
            </div>

            @if($submissions->total() > 0)
                <button
                    type="button"
                    @click="showDeleteAllModal = true; confirmed = false"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-[2px] border border-red-300 text-red-600 bg-red-50/70 hover:bg-red-600 hover:text-white hover:border-red-600 transition-colors shadow-2xs whitespace-nowrap cursor-pointer self-start sm:self-auto"
                    title="Delete all {{ strtolower($deleteScopeLabel) }}"
                >
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                    </svg>
                    <span>Delete All {{ $deleteScopeLabel }} ({{ $submissions->total() }})</span>
                </button>
            @endif
        </div>

        <div class="flex items-center gap-1.5 sm:gap-2 border-b border-slate-200 pb-2 overflow-x-auto no-scrollbar py-1">
            <a href="{{ route('admin.inbox.index') }}" class="px-3 py-1.5 text-xs font-semibold rounded-[2px] shrink-0 whitespace-nowrap {{ !request('type') ? 'bg-brand-500 text-white' : 'text-slate-600 hover:bg-slate-100' }}">All Messages</a>
            <a href="{{ route('admin.inbox.index', ['type' => 'contact']) }}" class="px-3 py-1.5 text-xs font-semibold rounded-[2px] shrink-0 whitespace-nowrap {{ request('type') === 'contact' ? 'bg-brand-500 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Contact Form</a>
            <a href="{{ route('admin.inbox.index', ['type' => 'consulting']) }}" class="px-3 py-1.5 text-xs font-semibold rounded-[2px] shrink-0 whitespace-nowrap {{ request('type') === 'consulting' ? 'bg-brand-500 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Speaking / Consulting</a>
        </div>

        <!-- Delete All Messages Confirmation Modal -->
        <div
            x-show="showDeleteAllModal"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
            @keydown.escape.window="showDeleteAllModal = false"
        >
            <div
                x-show="showDeleteAllModal"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                @click.outside="showDeleteAllModal = false"
                class="bg-white rounded-[2px] shadow-lift max-w-lg w-full p-6 sm:p-7 border border-slate-200 space-y-5"
            >
                <div class="flex items-start gap-4">
                    <div class="size-11 rounded-full bg-red-100 text-red-600 flex items-center justify-center shrink-0 border border-red-200">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="font-display text-lg font-semibold text-ink">Delete All {{ $deleteScopeLabel }}?</h3>
                        <p class="text-xs text-slate mt-1">This action is permanent and cannot be undone.</p>
                    </div>
                </div>

                <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-[2px] text-amber-900 text-xs leading-relaxed">
                    You are about to permanently delete all <span class="font-bold text-amber-950">{{ $submissions->total() }}</span> {{ strtolower($deleteScopeLabel) }}. Once deleted, they cannot be recovered.
                </div>

                <form action="{{ $destroyAllAction }}" method="POST" class="space-y-4 pt-1" onsubmit="return confirm('FINAL CAUTION: Are you sure you want to permanently delete all {{ $submissions->total() }} {{ strtolower($deleteScopeLabel) }}?')">
                    @csrf
                    @method('DELETE')
                    @if($activeType)
                        <input type="hidden" name="type" value="{{ $activeType }}">
                    @endif

                    <label class="flex items-start gap-2.5 p-3 rounded-[2px] bg-slate-50 border border-slate-200 text-xs text-slate-800 cursor-pointer select-none hover:bg-slate-100/70 transition-colors">
                        <input
                            type="checkbox"
                            x-model="confirmed"
                            class="mt-0.5 size-4 text-red-600 rounded-[2px] border-slate-300 focus:ring-red-500 cursor-pointer"
                        >
                        <span class="font-medium">
                            I understand this is permanent and confirm I want to delete all {{ strtolower($deleteScopeLabel) }}.
                        </span>
                    </label>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button
                            type="button"
                            @click="showDeleteAllModal = false"
                            class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 rounded-[2px] border border-slate-200 hover:bg-slate-50 transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="!confirmed"
                            :class="!confirmed ? 'opacity-40 cursor-not-allowed bg-red-400' : 'bg-red-600 hover:bg-red-700 shadow-sm'"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white rounded-[2px] transition-colors"
                        >
                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                            <span>Proceed to Delete All</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-[2px] overflow-x-auto shadow-sm">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase font-semibold text-slate-500">
                    <tr>
                        <th class="p-4">Sender</th>
                        <th class="p-4">Type</th>
                        <th class="p-4">Subject</th>
                        <th class="p-4">Date</th>
                        <th class="p-4">Status</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($submissions as $sub)
                        <tr class="hover:bg-slate-50">
                            <td class="p-4">
                                <span class="font-semibold text-ink block">{{ $sub->name }}</span>
                                <span class="text-xs text-muted">{{ $sub->email }}</span>
                            </td>
                            <td class="p-4">
                                <span class="text-xs uppercase font-mono px-2 py-0.5 rounded-[2px] {{ $sub->type === 'consulting' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $sub->type }}
                                </span>
                            </td>
                            <td class="p-4 text-xs font-medium text-slate-800">{{ $sub->subject }}</td>
                            <td class="p-4 text-xs font-mono">{{ $sub->created_at->format('M d, Y') }}</td>
                            <td class="p-4">
                                <span class="px-2 py-0.5 text-xs font-bold rounded-[2px] {{ $sub->read_at ? 'bg-slate-100 text-slate-500' : 'bg-green-100 text-green-800' }}">
                                    {{ $sub->read_at ? 'Read' : 'New' }}
                                </span>
                            </td>
                            <td class="p-4 text-right space-x-2">
                                <a href="{{ route('admin.inbox.show', $sub) }}" class="text-brand-500 hover:underline text-xs">View</a>
                                <form action="{{ route('admin.inbox.destroy', $sub) }}" method="POST" class="inline" onsubmit="return confirm('Delete message?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-500 hover:underline text-xs">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-xs text-slate-400">No submissions found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $submissions->links() }}
    </div>
</x-layouts.admin>
