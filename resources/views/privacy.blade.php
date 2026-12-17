<x-layouts.app title="Privacy" description="What State Nurseries counts about visits, and what it doesn't keep.">
    <h1 class="text-2xl font-semibold">Privacy</h1>
    <div class="mt-4 max-w-2xl space-y-4 text-stone-800">
        <p>State Nurseries has no accounts, no ads and no cookies, and it doesn't use outside analytics or tracking services.</p>

        <h2 class="text-lg font-semibold">What we count</h2>
        <p>To see whether the site is useful, it adds one to a daily total for:</p>
        <ul class="list-disc space-y-1 pl-6">
            <li>the page you viewed;</li>
            <li>the website that linked you here, if any (only its name, such as google.com);</li>
            <li>the plant name you searched for, and whether it found anything.</li>
        </ul>
        <p>Only these daily totals are kept, for about a year. Nothing records who you are: no IP address, no cookie, no browser or device details, and nothing that ties one page view to another.</p>

        <h2 class="text-lg font-semibold">Our web host</h2>
        <p>Like most websites, our hosting provider (IONOS) may keep standard server logs, which include IP addresses, for security and troubleshooting. We don't use them to track visitors.</p>

        <h2 class="text-lg font-semibold">Links to nurseries</h2>
        <p>When you follow a link to a nursery's store or website, that site's own privacy policy applies.</p>

        @if (config('site.corrections_email'))
            <p>Questions? Email <a class="text-green-800 underline" href="mailto:{{ config('site.corrections_email') }}">{{ config('site.corrections_email') }}</a>.</p>
        @endif
    </div>
</x-layouts.app>
