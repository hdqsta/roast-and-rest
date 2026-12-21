<button {{ $attributes->merge(['type' => 'submit', 'class' => 'btn bg-error text-accent-ink hover:opacity-90']) }}>
    {{ $slot }}
</button>
