{{-- The "+" menu: each shortcut opens the Add form of its own page and comes back here after saving (QuickRecordService) --}}
<dialog id="quick-add-modal" class="qr-menu" aria-labelledby="quick-add-title" onclick="if (event.target === this) this.close()">
    <div class="qr-head">
        <h2 id="quick-add-title">Quick Record</h2>
        <button type="button" onclick="window.closeQuickAdd()" aria-label="Close">&times;</button>
    </div>
    <nav class="qr-list" aria-label="Quick Record">
        @foreach($shortcuts as $label => $shortcut)
            <a href="{{ $shortcut['url'] }}"><x-nav-icon :name="$shortcut['icon']" /><span>{{ $label }}</span></a>
        @endforeach
    </nav>
</dialog>
<script>
    window.openQuickAdd = () => document.getElementById('quick-add-modal').showModal();
    window.closeQuickAdd = () => document.getElementById('quick-add-modal').close();
</script>
