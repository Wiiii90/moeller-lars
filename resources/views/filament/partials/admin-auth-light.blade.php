{{-- Auth artwork: individually shaped pigment ribbons and electric branches.
     All shapes are filled, tapered and filtered before masking. No line strokes.
     The same geometry is reused for the login and startup surface. --}}
<div class="admin-auth-light-field" aria-hidden="true">
    <svg viewBox="0 0 1200 800" preserveAspectRatio="none" focusable="false" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <radialGradient id="{{ $prefix }}-berry">
                <stop offset="0" class="auth-light-primary auth-light-stop--core" />
                <stop offset=".32" class="auth-light-primary auth-light-stop--body" />
                <stop offset=".66" class="auth-light-primary auth-light-stop--edge" />
                <stop offset="1" class="auth-light-primary" stop-opacity="0" />
            </radialGradient>
            <radialGradient id="{{ $prefix }}-warm">
                <stop offset="0" class="auth-light-secondary auth-light-stop--core" />
                <stop offset=".32" class="auth-light-secondary auth-light-stop--body" />
                <stop offset=".66" class="auth-light-secondary auth-light-stop--edge" />
                <stop offset="1" class="auth-light-secondary" stop-opacity="0" />
            </radialGradient>
            <radialGradient id="{{ $prefix }}-gold">
                <stop offset="0" class="auth-light-gold auth-light-stop--core" />
                <stop offset=".32" class="auth-light-gold auth-light-stop--body" />
                <stop offset=".66" class="auth-light-gold auth-light-stop--edge" />
                <stop offset="1" class="auth-light-gold" stop-opacity="0" />
            </radialGradient>
            <radialGradient id="{{ $prefix }}-mint">
                <stop offset="0" class="auth-light-mint auth-light-stop--core" />
                <stop offset=".32" class="auth-light-mint auth-light-stop--body" />
                <stop offset=".66" class="auth-light-mint auth-light-stop--edge" />
                <stop offset="1" class="auth-light-mint" stop-opacity="0" />
            </radialGradient>
            <radialGradient id="{{ $prefix }}-cool">
                <stop offset="0" class="auth-light-cool auth-light-stop--core" />
                <stop offset=".32" class="auth-light-cool auth-light-stop--body" />
                <stop offset=".66" class="auth-light-cool auth-light-stop--edge" />
                <stop offset="1" class="auth-light-cool" stop-opacity="0" />
            </radialGradient>
            <linearGradient id="{{ $prefix }}-berry-west" gradientUnits="userSpaceOnUse" x1="286" y1="310" x2="-520" y2="130">
                <stop offset="0" class="auth-light-primary" stop-opacity="1" />
                <stop offset=".25" class="auth-light-primary" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-primary" stop-opacity=".40" />
                <stop offset="1" class="auth-light-primary" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-mint-west" gradientUnits="userSpaceOnUse" x1="285" y1="470" x2="-330" y2="560">
                <stop offset="0" class="auth-light-mint" stop-opacity="1" />
                <stop offset=".25" class="auth-light-mint" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-mint" stop-opacity=".40" />
                <stop offset="1" class="auth-light-mint" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-gold-north" gradientUnits="userSpaceOnUse" x1="460" y1="230" x2="300" y2="-105">
                <stop offset="0" class="auth-light-gold" stop-opacity="1" />
                <stop offset=".25" class="auth-light-gold" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-gold" stop-opacity=".40" />
                <stop offset="1" class="auth-light-gold" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-berry-north" gradientUnits="userSpaceOnUse" x1="690" y1="225" x2="735" y2="-220">
                <stop offset="0" class="auth-light-primary" stop-opacity="1" />
                <stop offset=".25" class="auth-light-primary" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-primary" stop-opacity=".40" />
                <stop offset="1" class="auth-light-primary" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-cool-northeast" gradientUnits="userSpaceOnUse" x1="898" y1="245" x2="1430" y2="-140">
                <stop offset="0" class="auth-light-cool" stop-opacity="1" />
                <stop offset=".25" class="auth-light-cool" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-cool" stop-opacity=".40" />
                <stop offset="1" class="auth-light-cool" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-warm-east" gradientUnits="userSpaceOnUse" x1="910" y1="340" x2="1810" y2="240">
                <stop offset="0" class="auth-light-secondary" stop-opacity="1" />
                <stop offset=".25" class="auth-light-secondary" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-secondary" stop-opacity=".40" />
                <stop offset="1" class="auth-light-secondary" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-mint-east" gradientUnits="userSpaceOnUse" x1="925" y1="510" x2="1660" y2="675">
                <stop offset="0" class="auth-light-mint" stop-opacity="1" />
                <stop offset=".25" class="auth-light-mint" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-mint" stop-opacity=".40" />
                <stop offset="1" class="auth-light-mint" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-berry-southwest" gradientUnits="userSpaceOnUse" x1="400" y1="570" x2="-60" y2="925">
                <stop offset="0" class="auth-light-primary" stop-opacity="1" />
                <stop offset=".25" class="auth-light-primary" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-primary" stop-opacity=".40" />
                <stop offset="1" class="auth-light-primary" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-gold-south" gradientUnits="userSpaceOnUse" x1="650" y1="570" x2="510" y2="1020">
                <stop offset="0" class="auth-light-gold" stop-opacity="1" />
                <stop offset=".25" class="auth-light-gold" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-gold" stop-opacity=".40" />
                <stop offset="1" class="auth-light-gold" stop-opacity="0" />
            </linearGradient>
            <linearGradient id="{{ $prefix }}-cool-south" gradientUnits="userSpaceOnUse" x1="845" y1="570" x2="1015" y2="885">
                <stop offset="0" class="auth-light-cool" stop-opacity="1" />
                <stop offset=".25" class="auth-light-cool" stop-opacity=".85" />
                <stop offset=".59" class="auth-light-cool" stop-opacity=".40" />
                <stop offset="1" class="auth-light-cool" stop-opacity="0" />
            </linearGradient>
            <filter id="{{ $prefix }}-pigment-soft" x="-30%" y="-40%" width="160%" height="180%" color-interpolation-filters="sRGB">
                <feGaussianBlur stdDeviation="30" />
            </filter>
            <filter id="{{ $prefix }}-electric-soft" x="-30%" y="-40%" width="160%" height="180%" color-interpolation-filters="sRGB">
                <feGaussianBlur stdDeviation="15" />
            </filter>
            <mask id="{{ $prefix }}-outside" maskUnits="userSpaceOnUse" x="-900" y="-700" width="3000" height="2200">
                <rect x="-900" y="-700" width="3000" height="2200" fill="white" />
                <rect x="240" y="200" width="720" height="400" fill="black" />
            </mask>
        </defs>
        <g @unless($startup ?? false) mask="url(#{{ $prefix }}-outside)" @endunless>
            {{-- Broad, overlapping color sources anchored at the opening. The
                 distribution is intentionally unequal, not a ring of copies. --}}
            <g class="auth-light-wash">
                <ellipse cx="225" cy="292" rx="301" ry="152" transform="rotate(13 225 292)" fill="url(#{{ $prefix }}-berry)" opacity=".72" />
                <ellipse cx="174" cy="479" rx="270" ry="136" transform="rotate(-18 174 479)" fill="url(#{{ $prefix }}-mint)" opacity=".59" />
                <ellipse cx="378" cy="179" rx="213" ry="159" transform="rotate(38 378 179)" fill="url(#{{ $prefix }}-gold)" opacity=".61" />
                <ellipse cx="649" cy="175" rx="253" ry="145" transform="rotate(-27 649 175)" fill="url(#{{ $prefix }}-berry)" opacity=".62" />
                <ellipse cx="939" cy="269" rx="277" ry="145" transform="rotate(-21 939 269)" fill="url(#{{ $prefix }}-warm)" opacity=".69" />
                <ellipse cx="1018" cy="474" rx="263" ry="118" transform="rotate(19 1018 474)" fill="url(#{{ $prefix }}-cool)" opacity=".58" />
                <ellipse cx="424" cy="624" rx="220" ry="160" transform="rotate(-36 424 624)" fill="url(#{{ $prefix }}-berry)" opacity=".57" />
                <ellipse cx="778" cy="613" rx="243" ry="122" transform="rotate(11 778 613)" fill="url(#{{ $prefix }}-mint)" opacity=".52" />
                {{-- Light-only pigment blooms overlap existing sources, rather than forming a second ring. --}}
                <g class="auth-light-blooms">
                    <ellipse cx="198" cy="225" rx="116" ry="99" transform="rotate(-27 198 225)" fill="url(#{{ $prefix }}-berry)" opacity=".37" />
                    <ellipse cx="116" cy="405" rx="142" ry="89" transform="rotate(18 116 405)" fill="url(#{{ $prefix }}-mint)" opacity=".29" />
                    <ellipse cx="307" cy="120" rx="106" ry="91" fill="url(#{{ $prefix }}-warm)" opacity=".32" />
                    <ellipse cx="558" cy="169" rx="154" ry="102" transform="rotate(-12 558 169)" fill="url(#{{ $prefix }}-berry)" opacity=".33" />
                    <ellipse cx="800" cy="111" rx="91" ry="82" transform="rotate(33 800 111)" fill="url(#{{ $prefix }}-cool)" opacity=".29" />
                    <ellipse cx="1053" cy="295" rx="127" ry="105" transform="rotate(-36 1053 295)" fill="url(#{{ $prefix }}-gold)" opacity=".36" />
                    <ellipse cx="1007" cy="535" rx="105" ry="79" fill="url(#{{ $prefix }}-mint)" opacity=".31" />
                    <ellipse cx="364" cy="663" rx="126" ry="95" transform="rotate(24 364 663)" fill="url(#{{ $prefix }}-warm)" opacity=".34" />
                    <ellipse cx="692" cy="662" rx="109" ry="81" transform="rotate(-17 692 662)" fill="url(#{{ $prefix }}-berry)" opacity=".27" />
                </g>
            </g>
            @if($startup ?? false)
                <g class="auth-light-wash auth-light-wash--center">
                    <ellipse cx="469" cy="367" rx="364" ry="211" fill="url(#{{ $prefix }}-berry)" opacity=".74" />
                    <ellipse cx="748" cy="424" rx="340" ry="198" fill="url(#{{ $prefix }}-warm)" opacity=".68" />
                    <ellipse cx="598" cy="450" rx="278" ry="169" fill="url(#{{ $prefix }}-mint)" opacity=".60" />
                </g>
            @endif
            <g class="auth-light-region auth-light-region--left">
                <g class="auth-pigment-field" filter="url(#{{ $prefix }}-pigment-soft)">
                    <path fill="url(#{{ $prefix }}-berry-west)" opacity="0.88" d="M344 182 C272 162 226 185 178 165 L104 111 Q77 130 21 112 L-124 62 Q-184 81 -296 28 L-462 -15 Q-366 37 -321 87 L-198 105 Q-119 147 -45 136 L50 222 Q119 254 82 275 L-52 269 Q-131 305 -242 284 L-387 340 Q-236 318 -140 339 L-32 321 Q55 341 122 313 L211 353 Q272 362 328 344 Z" />
                    <path fill="url(#{{ $prefix }}-mint-west)" opacity="0.78" d="M320 342 Q234 350 190 389 L125 374 54 407 -37 396 -108 439 -289 422 -191 458 -90 470 -13 451 64 482 Q133 526 195 480 L144 559 42 608 -30 688 90 640 205 615 260 555 330 580 Z" />
                    <path fill="url(#{{ $prefix }}-gold-north)" opacity="0.48" d="M307 242 Q239 191 214 126 L175 114 130 40 158 130 143 163 202 209 168 232 245 286 Z" />
                </g>
                <g class="auth-electric-field">
                    <g filter="url(#{{ $prefix }}-electric-soft)" class="auth-light-vein">
                    <path fill="url(#{{ $prefix }}-berry-west)" opacity="0.96" d="M314 233 L246 214 194 228 133 186 71 203 -13 142 -85 164 -179 91 -250 112 -352 35 -472 45 -598 -12 -478 64 -367 54 -265 136 -180 117 -90 192 -18 164 65 235 135 214 195 267 278 244 323 269 Z" />
                    <path fill="url(#{{ $prefix }}-berry-west)" opacity="0.65" d="M139 206 L92 148 28 134 -14 73 -83 51 -39 92 2 157 73 168 105 221 Z M-177 110 L-209 67 -274 56 -321 -9 -259 37 -192 47 -151 125 Z M-13 155 L-69 228 -150 244 -208 301 -131 259 -51 247 22 169 Z" />
                    <path fill="url(#{{ $prefix }}-mint-west)" opacity="0.84" d="M320 427 Q257 421 209 453 L152 429 91 465 20 448 -61 499 -162 484 -227 544 -324 552 -221 562 -151 511 -58 524 23 475 91 489 155 456 210 480 280 451 Z" />
                    <path fill="url(#{{ $prefix }}-mint-west)" opacity="0.48" d="M152 450 L121 518 55 541 19 606 68 557 140 536 179 456 Z M-60 513 L-113 574 -194 600 -102 593 -34 512 Z" />
                        <path fill="url(#{{ $prefix }}-mint-west)" opacity=".57" d="M253 367 L194 350 159 323 113 338 74 310 -3 326 39 337 77 332 115 358 162 343 192 370 258 380 Z M115 348 L86 381 31 387 -8 427 40 400 95 395 131 353 Z" />
                    </g>
                </g>
            </g>
            <g class="auth-light-region auth-light-region--top">
                <g class="auth-pigment-field" filter="url(#{{ $prefix }}-pigment-soft)">
                    <path fill="url(#{{ $prefix }}-gold-north)" opacity="0.79" d="M278 300 Q290 231 255 200 L207 159 221 101 159 32 243 78 265 137 322 162 Q355 120 349 83 L385 24 375 -90 413 25 392 111 Q427 145 414 202 L492 288 Z" />
                    <path fill="url(#{{ $prefix }}-berry-north)" opacity="0.83" d="M457 268 Q481 226 456 186 L508 141 490 82 543 36 526 -79 577 17 559 89 Q595 111 592 153 L628 183 Q685 156 666 99 L727 60 744 -66 784 -132 761 -22 785 54 733 121 Q758 168 718 218 L818 302 Z" />
                    <path fill="url(#{{ $prefix }}-cool-northeast)" opacity="0.68" d="M774 281 Q824 220 811 161 L872 113 868 59 940 18 1057 -96 984 39 918 91 944 146 907 185 1051 129 1113 72 1255 54 1165 112 1082 192 971 221 939 294 Z" />
                </g>
                <g class="auth-electric-field">
                    <g filter="url(#{{ $prefix }}-electric-soft)" class="auth-light-vein">
                    <path fill="url(#{{ $prefix }}-gold-north)" opacity="0.88" d="M361 252 L325 206 336 168 276 120 292 69 230 18 243 -60 206 21 265 75 250 128 307 180 289 221 331 264 Z" />
                    <path fill="url(#{{ $prefix }}-berry-north)" opacity="0.95" d="M581 261 L626 207 602 155 647 111 625 51 683 5 676 -58 731 -135 702 -52 717 17 652 62 676 118 629 161 658 215 610 268 Z" />
                    <path fill="url(#{{ $prefix }}-berry-north)" opacity="0.58" d="M628 161 L559 135 541 82 476 66 431 15 458 87 522 101 537 153 609 186 Z M649 112 L709 98 758 132 805 113 847 143 813 94 761 108 712 74 662 88 Z M684 1 L640 -38 633 -94 596 -142 615 -81 615 -24 677 24 Z" />
                    <path fill="url(#{{ $prefix }}-cool-northeast)" opacity="0.79" d="M866 251 Q900 204 883 164 L937 109 926 63 997 25 1016 -19 1098 -67 1034 -2 1024 40 950 76 962 122 906 178 929 224 903 267 Z" />
                        <path fill="url(#{{ $prefix }}-cool-northeast)" opacity=".61" d="M913 205 L966 161 1008 176 1064 120 1148 133 1191 88 1303 61 1202 108 1152 152 1069 142 1014 196 972 182 920 223 Z M1068 137 L1086 87 1128 65 1134 21 1144 75 1101 103 1090 138 Z" />
                    </g>
                </g>
            </g>
            <g class="auth-light-region auth-light-region--right">
                <g class="auth-pigment-field" filter="url(#{{ $prefix }}-pigment-soft)">
                    <path fill="url(#{{ $prefix }}-warm-east)" opacity="0.91" d="M859 191 Q931 153 1006 193 L1074 155 1162 172 1236 105 1378 130 1461 55 1715 17 1548 98 1442 177 1319 162 1235 231 1132 208 1063 255 Q1190 268 1274 313 L1421 299 1546 345 1438 326 1302 368 1152 322 1061 373 881 363 Z" />
                    <path fill="url(#{{ $prefix }}-mint-east)" opacity="0.78" d="M881 378 Q979 345 1029 394 L1089 413 1163 373 1246 395 1379 350 1305 426 1214 450 1126 452 1088 487 1190 530 1252 509 1405 568 1550 550 1453 608 1291 579 1210 610 1095 540 997 588 894 552 Z" />
                    <path fill="url(#{{ $prefix }}-cool-northeast)" opacity="0.48" d="M913 279 L989 227 1060 230 1128 180 1190 188 1135 229 1081 256 1159 269 1199 318 1115 295 1024 316 943 355 Z" />
                </g>
                <g class="auth-electric-field">
                    <g filter="url(#{{ $prefix }}-electric-soft)" class="auth-light-vein">
                    <path fill="url(#{{ $prefix }}-warm-east)" opacity="0.94" d="M875 284 L940 241 1004 257 1071 209 1140 238 1203 180 1301 202 1384 137 1473 157 1556 78 1698 103 1818 38 1694 122 1564 103 1480 185 1389 166 1304 231 1212 207 1147 263 1076 238 1010 288 941 267 886 314 Z" />
                    <path fill="url(#{{ $prefix }}-warm-east)" opacity="0.58" d="M1142 239 L1170 309 1242 328 1292 382 1259 309 1187 290 1164 231 Z M1383 150 L1380 94 1427 52 1445 -18 1447 62 1406 105 1410 166 Z M1564 98 L1603 164 1679 180 1738 240 1695 159 1621 147 1589 90 Z" />
                    <path fill="url(#{{ $prefix }}-mint-east)" opacity="0.86" d="M918 476 Q968 459 1019 493 L1080 470 1110 516 1181 504 1211 547 1315 557 1370 607 1462 591 1381 632 1300 580 1200 571 1172 530 1098 541 1071 502 1014 525 950 497 Z" />
                    <path fill="url(#{{ $prefix }}-mint-east)" opacity="0.52" d="M1113 524 L1149 450 1201 421 1237 350 1218 435 1168 466 1137 542 Z M1204 560 L1240 626 1315 646 1341 705 1326 630 1258 608 1226 551 Z" />
                    <path fill="url(#{{ $prefix }}-cool-northeast)" opacity="0.67" d="M940 385 L990 364 1038 389 1074 352 1116 357 1156 312 1233 295 1169 328 1126 380 1085 374 1044 415 990 389 947 411 Z" />
                        <path fill="url(#{{ $prefix }}-mint-east)" opacity=".53" d="M967 535 L1031 566 1044 605 1119 627 1160 685 1237 704 1272 758 1217 719 1148 704 1105 645 1025 623 1010 581 956 552 Z" />
                    </g>
                </g>
            </g>
            <g class="auth-light-region auth-light-region--bottom">
                <g class="auth-pigment-field" filter="url(#{{ $prefix }}-pigment-soft)">
                    <path fill="url(#{{ $prefix }}-berry-southwest)" opacity="0.84" d="M201 509 Q274 524 327 495 L395 537 450 521 482 597 423 649 394 722 329 748 291 834 177 883 251 816 273 732 349 686 348 642 270 657 228 695 115 678 222 632 251 583 Z" />
                    <path fill="url(#{{ $prefix }}-gold-south)" opacity="0.76" d="M431 527 Q518 541 568 512 L639 549 Q702 524 756 578 L721 637 759 704 707 765 726 854 665 809 650 725 680 667 603 637 570 715 512 739 499 815 420 917 464 800 440 731 512 669 500 606 Z" />
                    <path fill="url(#{{ $prefix }}-cool-south)" opacity="0.75" d="M713 534 Q785 529 835 550 L893 524 973 585 940 632 1002 676 1021 751 1102 826 1014 796 965 724 889 706 865 653 794 691 765 642 Z" />
                </g>
                <g class="auth-electric-field">
                    <g filter="url(#{{ $prefix }}-electric-soft)" class="auth-light-vein">
                    <path fill="url(#{{ $prefix }}-berry-southwest)" opacity="0.89" d="M342 552 L311 611 329 649 267 692 251 758 187 783 135 866 42 895 149 885 206 803 274 775 291 708 355 661 338 615 376 567 Z" />
                    <path fill="url(#{{ $prefix }}-berry-southwest)" opacity="0.54" d="M282 701 L208 687 167 716 88 711 165 738 214 712 298 725 Z M247 766 L302 813 294 862 324 914 317 855 332 805 267 748 Z" />
                    <path fill="url(#{{ $prefix }}-gold-south)" opacity="0.8" d="M610 550 Q592 599 626 635 L590 677 612 721 566 774 583 843 523 919 559 827 539 766 581 714 559 667 596 630 563 587 584 549 Z" />
                    <path fill="url(#{{ $prefix }}-cool-south)" opacity="0.72" d="M852 550 L890 602 874 643 933 684 918 734 981 780 991 851 1004 767 946 724 958 671 901 632 924 589 888 550 Z" />
                        <path fill="url(#{{ $prefix }}-gold-south)" opacity=".49" d="M608 640 L655 676 697 665 733 710 796 729 838 790 782 747 722 730 690 687 648 698 595 654 Z" />
                    </g>
                </g>
            </g>
        </g>
    </svg>
</div>
