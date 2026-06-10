<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'NSG TMS') — NSG Transport Management</title>
  <meta name="description" content="NSG Transportation Management System — Booking and fare management portal.">
  <link rel="stylesheet" href="{{ asset('css/tms.css') }}">
  @stack('head')
</head>
<body style="margin: 0; padding: 0;">

  <div style="display:flex;min-height:100vh;background:#f4f6f9;color:#212529;font-family:'Inter', system-ui, sans-serif;">
    
    {{-- Left Sidebar --}}
    <aside style="width:260px;background:#1a1c23;color:#a0aec0;display:flex;flex-direction:column;flex-shrink:0;border-right:1px solid #2d3748;font-size:13px">
      {{-- Sidebar Brand --}}
      <div style="height:60px;background:#111216;display:flex;align-items:center;padding:0 20px;gap:12px;border-bottom:1px solid #2d3748">
        <div style="width:36px;height:36px;background:#0288d1;border-radius:4px;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:18px">NG</div>
        <span style="color:#fff;font-weight:700;font-size:15px;letter-spacing:0.5px">NursesGroup <span style="color:#0288d1;font-size:10px;font-weight:500;display:block;margin-top:-2px">CRM PORTAL</span></span>
      </div>
      
      {{-- Sidebar Links --}}
      <div style="flex:1;padding:20px 10px;display:flex;flex-direction:column;gap:4px">
        <a href="{{ route('tms.dashboard') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.dashboard') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.dashboard') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>📊</span> Dashboard
        </a>
        <a href="{{ route('tms.book') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.book') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.book') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>📅</span> New Booking
        </a>
        <a href="{{ route('tms.trips.index') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.trips.*') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.trips.*') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>🚌</span> Trips
        </a>
        @if(auth()->user()->isAdmin())
        <a href="{{ route('tms.hospitals.index') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.hospitals.*') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.hospitals.*') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>🏥</span> Hospitals
        </a>
        @endif
        <a href="{{ route('tms.nurses.index') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.nurses.*') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.nurses.*') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>👤</span> Staff Management
        </a>
        <a href="{{ route('tms.drivers.index') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.drivers.*') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.drivers.*') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>🚗</span> Drivers
        </a>
        @if(auth()->user()->isAdmin())
        <a href="{{ route('tms.reports.index') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.reports.*') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.reports.*') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>📈</span> Reports
        </a>
        <a href="{{ route('tms.schedule.index') }}" style="display:flex;align-items:center;gap:10px;padding:10px 15px;color:#a0aec0;text-decoration:none;border-radius:4px;font-weight:500;transition:all 0.2s;{{ request()->routeIs('tms.schedule.*') ? 'background:#2d3748;color:#fff' : '' }}" onmouseover="this.style.color='#fff'" onmouseout="if(!{{ request()->routeIs('tms.schedule.*') ? 'true' : 'false' }}) this.style.color='#a0aec0'">
          <span>⚙</span> Schedule Config
        </a>
        @endif
      </div>
      
      {{-- Sidebar Footer with logout --}}
      @auth
      <div style="padding:15px;border-top:1px solid #2d3748">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
          <span style="font-size:11px;color:#a0aec0;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ auth()->user()->name }}</span>
          <form action="{{ route('logout') }}" method="POST" style="display:inline">
            @csrf
            <button type="submit" style="background:transparent;border:0;color:#f44336;cursor:pointer;font-size:11px;font-weight:700">Logout</button>
          </form>
        </div>
        <span style="font-size:10px;padding:2px 7px;border-radius:9999px;background:{{ auth()->user()->isAdmin() ? '#4f46e520' : '#0288d120' }};color:{{ auth()->user()->isAdmin() ? '#818cf8' : '#38bdf8' }};font-weight:700;letter-spacing:.04em">
          {{ auth()->user()->role_label }}
        </span>
      </div>
      @endauth
    </aside>
    
    {{-- Main Area --}}
    <div style="flex:1;display:flex;flex-direction:column;min-width:0">
      
      {{-- Top purple header --}}
      <header style="height:60px;background:#492770;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 20px;border-bottom:1px solid rgba(0,0,0,0.1)">
        <div style="display:flex;align-items:center;gap:15px">
          <span style="font-weight:700;font-size:12px;background:#00bcd4;color:#000;padding:2px 8px;border-radius:3px">Tech/Creative Leads</span>
          <span style="font-size:12px;color:rgba(255,255,255,0.7)" id="header-clock">Loading...</span>
        </div>
        <div style="display:flex;align-items:center;gap:12px">
          <span style="font-size:11px;background:rgba(255,255,255,0.1);padding:4px 10px;border-radius:9999px;font-weight:600">Phase 2</span>
          @auth
          <div style="display:flex;align-items:center;gap:8px">
            <span style="font-size:12px;font-weight:600">{{ auth()->user()->name }}</span>
            <div style="width:30px;height:30px;border-radius:50%;background:#0288d1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700">
              {{ substr(auth()->user()->name, 0, 1) }}
            </div>
          </div>
          @endauth
        </div>
      </header>
      
      {{-- Content Container --}}
      <main style="flex:1;padding:20px;overflow-y:auto;width:100%;box-sizing:border-box">
        @if($errors->any())
          <div class="alert alert-error" role="alert" style="margin-bottom:20px">
            <ul style="margin:0;padding-left:1.5rem">
              @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
              @endforeach
            </ul>
          </div>
        @endif
        @if(session('error'))
          <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif
        @if(session('success'))
          <div class="alert alert-success" role="alert">{{ session('success') }}</div>
        @endif

        @yield('content')
      </main>
      
    </div>
  </div>

  @stack('scripts')
  <script>
    (function() {
      function tick() {
        const now = new Date();
        const h = now.getHours().toString().padStart(2,'0');
        const m = now.getMinutes().toString().padStart(2,'0');
        const s = now.getSeconds().toString().padStart(2,'0');
        const ampm = h >= 12 ? 'PM' : 'AM';
        const h12 = ((parseInt(h) % 12) || 12).toString().padStart(2,'0');
        const el = document.getElementById('header-clock');
        if (el) el.textContent = `Time: ${h12}:${m}:${s} ${ampm}`;
      }
      tick();
      setInterval(tick, 1000);
    })();
  </script>
</body>
</html>
