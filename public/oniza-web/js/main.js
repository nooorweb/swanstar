// GSAP 动画
gsap.registerPlugin(ScrollTrigger);

// 导航栏滚动效果
gsap.to(".navbar", {
    scrollTrigger: {
        start: "top -100",
        end: 99999,
        toggleClass: {className: "scrolled", targets: ".navbar"}
    }
});

// 特性卡片动画
gsap.utils.toArray(".feature-card").forEach((card, i) => {
    gsap.from(card, {
        scrollTrigger: {
            trigger: card,
            start: "top bottom-=100",
            toggleActions: "play none none reverse"
        },
        y: 100,
        opacity: 0,
        duration: 1,
        delay: i * 0.2
    });
});

// 首屏动画
gsap.from(".hero-content", {
    duration: 1,
    y: 100,
    opacity: 0,
    ease: "power3.out"
});

gsap.from(".phone-mockup", {
    duration: 1,
    x: 100,
    opacity: 0,
    delay: 0.5,
    ease: "power3.out"
});

// 语言包
const translations = {
    en: {
        welcome: "Join Different Rooms — Make More Friends",
        subtitle: "Experience Swan Star chat like never before",
        home: "Home",
        features: "Features",
        about: "About",
        language: "Language",
        exploreMore: "Explore More",
        feature1Title: "Voice Chat",
        feature1Desc: "Join themed chat rooms and connect with friends globally.",
        feature2Title: "Fun Games",
        feature2Desc: "Enjoy casual games while chatting with friends.",
        feature3Title: "Virtual Gifts",
        feature3Desc: "Send unique virtual gifts and customize your profile.",
        showcaseTitle: "App Screenshots",
        showcase1Title: "Voice Chat Rooms",
        showcase1Desc: "Join themed chat rooms and connect with friends globally.",
        showcase3Title: "Virtual Gifts",
        showcase3Desc: "Send unique virtual gifts and customize your profile.",
        showcase4Title: "CP Ranking",
        showcase4Desc: "Build sweet relationships and climb the leaderboard.",
        showcase5Title: "Weekly Stars",
        showcase5Desc: "Compete to become the brightest star of the week.",
        showcase6Title: "Dynamic Space",
        showcase6Desc: "Share your life stories and connect with friends.",
        downloadNav: "Download",
        downloadTitle: "Download Swan Star",
        downloadSubtitle: "Get the latest APK — install and start chatting in voice rooms.",
        downloadCountLabel: "Total downloads",
        downloadSizeLabel: "APK size",
        downloadBtn: "Download APK",
        downloadBtnShort: "Download APK",
        downloadSoon: "APK coming soon — admin will upload from Swan Star panel.",
        quickLinks: "Quick Links",
        contactUs: "Contact Us",
        userAgreement: "User Agreement",
        privacyPolicy: "Privacy Policy"
    },
    ar: {
        welcome: "تواصل مع العالم",
        subtitle: "جرب الدردشة الصوتية المباشرة كما لم تجربها من قبل",
        home: "الرئيسية",
        features: "المميزات",
        about: "حول",
        language: "اللغة",
        exploreMore: "اكتشف المزيد",
        feature1Title: "الدردشة الصوتية",
        feature1Desc: "انضم إلى غرف الدردشة وتواصل مع الأصدقاء عالمياً.",
        feature2Title: "ألعاب ممتعة",
        feature2Desc: "استمتع بالألعاب أثناء الدردشة مع الأصدقاء.",
        feature3Title: "هدايا افتراضية",
        feature3Desc: "أرسل هدايا افتراضية فريدة وخصص ملفك الشخصي.",
        downloadNav: "تحميل",
        downloadTitle: "تحميل Swan Star",
        downloadSubtitle: "احصل على أحدث APK وابدأ الدردشة الصوتية.",
        downloadCountLabel: "إجمالي التحميلات",
        downloadSizeLabel: "حجم APK",
        downloadBtn: "تحميل APK",
        downloadBtnShort: "تحميل APK",
        downloadSoon: "APK قريباً — سيتم رفعه من لوحة Swan Star.",
        quickLinks: "روابط سريعة",
        contactUs: "اتصل بنا",
        userAgreement: "اتفاقية المستخدم",
        privacyPolicy: "سياسة الخصوصية"
    }
};

// 切换语言函数
function changeLanguage(lang) {
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
    
    document.querySelectorAll('[data-translate]').forEach(element => {
        const key = element.getAttribute('data-translate');
        if (translations[lang][key]) {
            element.textContent = translations[lang][key];
        }
    });

    localStorage.setItem('preferred-language', lang);
}

// 页面加载时设置默认语言
document.addEventListener('DOMContentLoaded', () => {
    const savedLanguage = localStorage.getItem('preferred-language');
    changeLanguage(savedLanguage || 'en');
});

// 鼠标移动效果
document.addEventListener('mousemove', (e) => {
    const cards = document.querySelectorAll('.feature-card');
    cards.forEach(card => {
        const rect = card.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        
        card.style.setProperty('--mouse-x', `${x}px`);
        card.style.setProperty('--mouse-y', `${y}px`);
    });
}); 