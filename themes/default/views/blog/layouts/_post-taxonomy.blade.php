                {{-- Categorías y etiquetas --}}
                @if(!empty($post->categories) || !empty($post->tags))
                @php
                    $txStyle=themeOption('blog.post_taxonomy_style','classic');
                    if(!in_array($txStyle,['classic','editorial','minimal'],true))$txStyle='classic';
                @endphp
                <div class="mt-5 pt-4 border-top post-taxonomy post-taxonomy--{{ $txStyle }}">
                    @if(!empty($post->categories))
                    <div class="mb-2 tx-category-row">
                        <span class="tx-section-label">{{ __('blog.categories') }}</span>
                        @foreach($post->categories as $__cat)
                        @php
                            $__cc = !empty($__cat->color) ? trim($__cat->color) : null;
                            if ($__cc) {
                                $__ch = ltrim($__cc, '#');
                                if (strlen($__ch) === 3) { $__ch = $__ch[0].$__ch[0].$__ch[1].$__ch[1].$__ch[2].$__ch[2]; }
                                $__cr = hexdec(substr($__ch,0,2)); $__cg = hexdec(substr($__ch,2,2)); $__cb = hexdec(substr($__ch,4,2));
                                $__cs = "background:rgba({$__cr},{$__cg},{$__cb},0.12);color:{$__cc};border-color:rgba({$__cr},{$__cg},{$__cb},0.35);";
                            } else {
                                $__cs = 'background:#fff8e6;color:#c47a00;border-color:rgba(240,208,128,0.8);';
                            }
                        @endphp
                        <a href="{{ blog_url($__cat->slug, 'category') }}" class="tx-chip tx-chip-cat" style="{{ $__cs }}">{{ $__cat->name }}</a>
                        @endforeach
                    </div>
                    @endif
                    @if(!empty($post->tags))
                    <div class="tx-tag-row">
                        <span class="tx-section-label">{{ __('blog.tags') }}</span>
                        @foreach($post->tags as $__tag)
                        @php
                            $__tc = !empty($__tag->color) ? trim($__tag->color) : null;
                            if ($__tc) {
                                $__th = ltrim($__tc, '#');
                                if (strlen($__th) === 3) { $__th = $__th[0].$__th[0].$__th[1].$__th[1].$__th[2].$__th[2]; }
                                $__tr = hexdec(substr($__th,0,2)); $__tg = hexdec(substr($__th,2,2)); $__tb = hexdec(substr($__th,4,2));
                                $__ts = "background:rgba({$__tr},{$__tg},{$__tb},0.10);color:{$__tc};border-color:rgba({$__tr},{$__tg},{$__tb},0.32);";
                            } else {
                                $__ts = 'background:#eaf0fb;color:#1a4fa0;border-color:rgba(154,184,232,0.8);';
                            }
                        @endphp
                        <a href="{{ blog_url($__tag->slug, 'tag') }}" class="tx-chip tx-chip-tag" style="{{ $__ts }}">{{ $__tag->name }}</a>
                        @endforeach
                    </div>
                    @endif
                    <style>
                    .tx-section-label {
                        display: inline-block;
                        font-size: 10px;
                        font-weight: 600;
                        text-transform: uppercase;
                        letter-spacing: 0.1em;
                        color: #9ca3af;
                        margin-right: 6px;
                        vertical-align: middle;
                    }
                    .tx-chip {
                        display: inline-block;
                        padding: 2px 8px;
                        font-family: 'JetBrains Mono', 'Fira Mono', 'Courier New', monospace;
                        font-size: 10.5px;
                        font-weight: 500;
                        letter-spacing: 0.07em;
                        text-transform: uppercase;
                        border-radius: 3px;
                        border: 1px solid;
                        text-decoration: none;
                        white-space: nowrap;
                        transition: filter 0.15s ease, opacity 0.15s ease;
                        line-height: 1.7;
                    }
                    .tx-chip:hover { filter: brightness(0.88); opacity: 0.9; text-decoration: none; }
                    .tx-chip:visited { color: inherit; }
                    @media (max-width: 575px) {
                        .tx-chip { font-size: 9.5px; padding: 2px 6px; }
                    }

                    /* Opt-in typography: site colours, readable labels and naturally wrapping topics. */
                    .post-taxonomy--editorial,.post-taxonomy--minimal{--tx-accent:var(--content-link-color,#93432f);--tx-ink:var(--content-heading-color,#172a3b);}
                    .post-taxonomy--editorial{padding:22px 24px!important;border:1px solid #e8e0d7!important;border-radius:8px;background:#f8f5ef;}
                    .post-taxonomy--editorial .tx-category-row,.post-taxonomy--editorial .tx-tag-row,.post-taxonomy--minimal .tx-category-row,.post-taxonomy--minimal .tx-tag-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px;}
                    .post-taxonomy--editorial .tx-tag-row{margin-top:15px;padding-top:15px;border-top:1px solid #e8e0d7;}
                    .post-taxonomy--editorial .tx-section-label,.post-taxonomy--minimal .tx-section-label{font-weight:600;line-height:1.5;font-family:inherit;font-size:11px;letter-spacing:.04em;color:#66717c;min-width:82px;margin-right:6px;}
                    .post-taxonomy--editorial .tx-chip,.post-taxonomy--minimal .tx-chip{font-family:inherit;font-size:.8rem;line-height:1.5;letter-spacing:0;text-transform:none;white-space:normal;overflow-wrap:anywhere;max-width:100%;transition:background-color .15s ease,color .15s ease;}
                    .post-taxonomy--editorial .tx-chip-cat,.post-taxonomy--editorial .tx-chip-cat:visited{padding:6px 12px;border-radius:5px;border:1px solid color-mix(in srgb,var(--tx-accent) 25%,#fff)!important;background:color-mix(in srgb,var(--tx-accent) 9%,#fff)!important;color:var(--tx-accent)!important;font-weight:600;}
                    .post-taxonomy--editorial .tx-chip-tag,.post-taxonomy--editorial .tx-chip-tag:visited{padding:4px 6px;border:0!important;border-radius:3px;background:transparent!important;color:#526170!important;font-weight:400;}
                    .post-taxonomy--editorial .tx-chip-tag:before{content:'#';color:#a59083;margin-right:2px;}
                    .post-taxonomy--editorial .tx-chip:hover,.post-taxonomy--minimal .tx-chip:hover{filter:none;opacity:1;color:var(--tx-accent)!important;background:color-mix(in srgb,var(--tx-accent) 8%,#fff)!important;}
                    .post-taxonomy--minimal{padding-top:20px!important;}
                    .post-taxonomy--minimal .tx-chip,.post-taxonomy--minimal .tx-chip:visited{background:transparent!important;border:0!important;border-radius:0;padding:3px 0;color:var(--tx-ink)!important;}
                    .post-taxonomy--minimal .tx-chip:after{content:'·';margin-left:10px;color:#a6aeb7;}
                    .post-taxonomy--minimal .tx-chip:last-child:after{content:none;}
                    .post-taxonomy--minimal .tx-chip-cat{font-weight:600;}
                    .post-taxonomy--minimal .tx-tag-row{margin-top:8px;}
                    .post-taxonomy--editorial a:focus-visible,.post-taxonomy--minimal a:focus-visible{outline:2px solid var(--tx-accent);outline-offset:3px;}
                    @media(max-width:575px){.post-taxonomy--editorial{padding:18px!important;}.post-taxonomy--editorial .tx-section-label,.post-taxonomy--minimal .tx-section-label{width:100%;margin-bottom:2px;}.post-taxonomy--editorial .tx-chip,.post-taxonomy--minimal .tx-chip{font-size:.78rem;}}
                    </style>
                </div>
                @endif

