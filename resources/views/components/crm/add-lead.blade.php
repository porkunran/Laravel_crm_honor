{{-- Floating on phones; the top bar has the button on larger screens. --}}
<a href="{{ route('leads.create') }}" aria-label="Add lead" class="fixed bottom-[calc(5rem+env(safe-area-inset-bottom))] right-4 z-20 flex size-14 items-center justify-center rounded-[1.125rem] bg-brand text-on-brand shadow-pop hover:bg-brand-hover sm:hidden"><x-ui.icon name="plus" class="size-6" /></a>
