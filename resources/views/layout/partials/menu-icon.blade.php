{{-- Educora: ícones coloridos próprios do menu lateral (desenho original). Sem ícone conhecido: Font Awesome. --}}
@switch($icon)
    @case('fa-map')
        <span class="edu-ico edu-ico-mapa" aria-hidden="true"><svg viewBox="0 0 32 32">
            <path d="M3 7l8-3 10 3 8-3v21l-8 3-10-3-8 3z" fill="#2EC4B6"/>
            <path d="M11 4v21l10 3V7z" fill="#7FE0D6"/>
            <path d="M5 18c3-2 5 2 8 0s5-3 8-1 4 1 6 0" stroke="#fff" stroke-width="1.6" fill="none" stroke-dasharray="2 2"/>
            <path d="M22.5 6.5a4.5 4.5 0 0 0-4.5 4.5c0 3.4 4.5 8 4.5 8s4.5-4.6 4.5-8a4.5 4.5 0 0 0-4.5-4.5z" fill="#F0384F"/>
            <circle cx="22.5" cy="11" r="1.8" fill="#fff"/></svg></span>
        @break
    @case('fa-user')
        <span class="edu-ico edu-ico-pessoas" aria-hidden="true"><svg viewBox="0 0 32 32">
            <path d="M5 29c.8-6.2 5.3-10 11-10s10.2 3.8 11 10z" fill="#3D8BFD"/>
            <path d="M13 19.4l3 4.6 3-4.6" fill="#fff"/>
            <circle cx="16" cy="11" r="6" fill="#F6C59E"/>
            <path d="M10 10.5C10 6.4 12.6 4 16 4s6 2.4 6 6.2c-1.6-1.6-3.6-2.4-6-2.4s-4.3.9-6 2.7z" fill="#5B3A29"/>
            <circle cx="13.8" cy="11.6" r=".9" fill="#3a2a20"/><circle cx="18.2" cy="11.6" r=".9" fill="#3a2a20"/>
            <path d="M14 14.2c1.2 1 2.8 1 4 0" stroke="#C2553F" stroke-width="1.1" fill="none" stroke-linecap="round"/></svg></span>
        @break
    @case('fa-leanpub')
        <span class="edu-ico edu-ico-escola" aria-hidden="true"><svg viewBox="0 0 32 32">
            <path d="M16 4v5" stroke="#5B3A29" stroke-width="1.4"/><path d="M16 4h6l-1.5 1.7L22 7.4h-6z" fill="#1BB3A4"/>
            <path d="M3 15L16 8l13 7z" fill="#F0384F"/>
            <rect x="5" y="15" width="22" height="13" fill="#FFC94D"/>
            <rect x="13" y="20" width="6" height="8" rx="1" fill="#3D8BFD"/>
            <rect x="7.5" y="18" width="3.5" height="3.5" fill="#fff"/><rect x="21" y="18" width="3.5" height="3.5" fill="#fff"/>
            <circle cx="16" cy="13" r="1.8" fill="#fff"/><rect x="3" y="27.5" width="26" height="1.8" rx=".9" fill="#2E8B57"/></svg></span>
        @break
    @case('fa-users')
        <span class="edu-ico edu-ico-equipe" aria-hidden="true"><svg viewBox="0 0 32 32">
            <path d="M1.5 27c.5-4.2 3.2-6.8 6.5-6.8s6 2.6 6.5 6.8z" fill="#FFB347"/>
            <path d="M17.5 27c.5-4.2 3.2-6.8 6.5-6.8s6 2.6 6.5 6.8z" fill="#2EC4B6"/>
            <circle cx="8" cy="15.5" r="3.6" fill="#E0A27E"/><circle cx="24" cy="15.5" r="3.6" fill="#F6C59E"/>
            <path d="M8.5 29c.7-5.6 3.6-8.6 7.5-8.6s6.8 3 7.5 8.6z" fill="#8B5CF6"/>
            <circle cx="16" cy="13" r="4.4" fill="#C98B62"/>
            <path d="M11.6 12.4c0-3 2-4.8 4.4-4.8s4.4 1.8 4.4 4.6c-1.2-1-2.6-1.6-4.4-1.6s-3.2.6-4.4 1.8z" fill="#2b1d14"/></svg></span>
        @break
    @case('fa-bar-chart')
        <span class="edu-ico edu-ico-censo" aria-hidden="true"><svg viewBox="0 0 32 32">
            <path d="M4 4v24h25" stroke="#4A5A6A" stroke-width="2" fill="none" stroke-linecap="round"/>
            <rect x="7.5" y="17" width="4.5" height="10" rx="1" fill="#2EC4B6"/>
            <rect x="14" y="12" width="4.5" height="15" rx="1" fill="#FFC94D"/>
            <rect x="20.5" y="8" width="4.5" height="19" rx="1" fill="#FF5C8A"/>
            <path d="M8 13l7-5 5 3 7-6" stroke="#3D8BFD" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="27" cy="5" r="1.8" fill="#3D8BFD"/></svg></span>
        @break
    @case('fa-gear')
    @case('fa-cog')
        <span class="edu-ico edu-ico-config" aria-hidden="true"><svg viewBox="0 0 32 32">
            <path d="M18 3l.8 3.3a10 10 0 0 1 2.7 1.1l2.9-1.8 2.8 2.8-1.8 2.9a10 10 0 0 1 1.1 2.7L29.8 14v4l-3.3.8a10 10 0 0 1-1.1 2.7l1.8 2.9-2.8 2.8-2.9-1.8a10 10 0 0 1-2.7 1.1L18 29.8h-4l-.8-3.3a10 10 0 0 1-2.7-1.1l-2.9 1.8-2.8-2.8 1.8-2.9a10 10 0 0 1-1.1-2.7L2.2 18v-4l3.3-.8a10 10 0 0 1 1.1-2.7L4.8 7.6l2.8-2.8 2.9 1.8a10 10 0 0 1 2.7-1.1L14 2.2z" fill="#8B5CF6"/>
            <path d="M16 6a10 10 0 0 1 9.4 6.6A10 10 0 0 0 6.6 12.6 10 10 0 0 1 16 6z" fill="#B69CFF" opacity=".7"/>
            <circle cx="16" cy="16" r="5.2" fill="#fff"/><circle cx="16" cy="16" r="2.6" fill="#FFC94D"/></svg></span>
        @break
    @default
        <i class="fa {{ $icon }}"></i>
@endswitch
