-- =====================================================
--  BuyParfum — Script d'installation de la base de données
--  MySQL 5.7+ / MariaDB 10.3+
-- =====================================================

CREATE DATABASE IF NOT EXISTS buyparfum CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE buyparfum;

-- ── Categories ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    slug        VARCHAR(110) NOT NULL UNIQUE,
    description TEXT,
    image       VARCHAR(255),
    is_active   TINYINT(1) DEFAULT 1,
    sort_order  SMALLINT UNSIGNED DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ── Products ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS products (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id      INT UNSIGNED NOT NULL,
    name             VARCHAR(180) NOT NULL,
    slug             VARCHAR(200) NOT NULL UNIQUE,
    description      TEXT,
    short_desc       VARCHAR(300),
    price            DECIMAL(12,2) NOT NULL,
    compare_price    DECIMAL(12,2) DEFAULT NULL,
    currency         VARCHAR(5)    DEFAULT 'NGN',
    sku              VARCHAR(60)   UNIQUE,
    gender           ENUM('Femme','Homme','Unisexe') DEFAULT 'Unisexe',
    size             VARCHAR(30),
    sizes_json       TEXT COMMENT 'JSON array of available sizes',
    concentration    VARCHAR(30),
    badge            VARCHAR(40),
    stock            INT UNSIGNED DEFAULT 0,
    notes_top        TEXT COMMENT 'JSON array',
    notes_heart      TEXT COMMENT 'JSON array',
    notes_base       TEXT COMMENT 'JSON array',
    images_json      TEXT COMMENT 'JSON array of image URLs',
    video_url        VARCHAR(255),
    rating_avg       DECIMAL(3,1) DEFAULT 0.0,
    rating_count     INT UNSIGNED DEFAULT 0,
    sold_count       INT UNSIGNED DEFAULT 0,
    views            INT UNSIGNED DEFAULT 0,
    is_active        TINYINT(1) DEFAULT 1,
    is_featured      TINYINT(1) DEFAULT 0,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at       TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
);

-- ── Users ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(120) NOT NULL,
    email          VARCHAR(160) NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    phone          VARCHAR(30),
    avatar         VARCHAR(255),
    address        TEXT,
    city           VARCHAR(80),
    country        VARCHAR(80),
    role           ENUM('customer','admin') DEFAULT 'customer',
    is_active      TINYINT(1) DEFAULT 1,
    remember_token VARCHAR(100),
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ── Sessions (auth tokens) ───────────────────────────
CREATE TABLE IF NOT EXISTS auth_tokens (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    token      VARCHAR(64) NOT NULL UNIQUE,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ── Orders ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS orders (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED,
    order_number     VARCHAR(30) NOT NULL UNIQUE,
    status           ENUM('pending','confirmed','processing','shipped','delivered','cancelled','refunded') DEFAULT 'pending',
    payment_status   ENUM('pending','paid','failed','refunded') DEFAULT 'pending',
    payment_method   VARCHAR(30),
    subtotal         DECIMAL(12,2) DEFAULT 0,
    discount         DECIMAL(12,2) DEFAULT 0,
    shipping_cost    DECIMAL(12,2) DEFAULT 0,
    total            DECIMAL(12,2) DEFAULT 0,
    currency         VARCHAR(5) DEFAULT 'NGN',
    coupon_code      VARCHAR(30),
    shipping_name    VARCHAR(120),
    shipping_email   VARCHAR(160),
    shipping_phone   VARCHAR(30),
    shipping_address TEXT,
    shipping_city    VARCHAR(80),
    shipping_country VARCHAR(80),
    shipping_zip     VARCHAR(20),
    delivery_method  ENUM('standard','express','pickup') DEFAULT 'standard',
    notes            TEXT,
    shipped_at       TIMESTAMP NULL,
    delivered_at     TIMESTAMP NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ── Order Items ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS order_items (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id     INT UNSIGNED NOT NULL,
    product_id   INT UNSIGNED,
    product_name VARCHAR(180) NOT NULL,
    product_img  VARCHAR(255),
    product_size VARCHAR(30),
    price        DECIMAL(12,2) NOT NULL,
    quantity     INT UNSIGNED NOT NULL DEFAULT 1,
    subtotal     DECIMAL(12,2) NOT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
);

-- ── Cart (session-based) ─────────────────────────────
CREATE TABLE IF NOT EXISTS cart_items (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(64) NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity   INT UNSIGNED DEFAULT 1,
    size       VARCHAR(30),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_cart_item (session_id, product_id, size)
);

-- ── Reviews ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS reviews (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED,
    author_name VARCHAR(100),
    rating      TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    title       VARCHAR(150),
    body        TEXT NOT NULL,
    is_approved TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE SET NULL
);

-- ── Wishlist ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS wishlists (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_wish (user_id, product_id)
);

-- ── Sliders (Hero Carousel) ──────────────────────────
CREATE TABLE IF NOT EXISTS sliders (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(200) NOT NULL,
    subtitle        VARCHAR(200),
    description     TEXT,
    image           VARCHAR(255),
    button_text     VARCHAR(80),
    button_url      VARCHAR(255),
    badge           VARCHAR(60),
    position        ENUM('left','center','right') DEFAULT 'left',
    text_color      VARCHAR(20) DEFAULT '#ffffff',
    overlay_opacity DECIMAL(3,2) DEFAULT 0.55,
    is_active       TINYINT(1) DEFAULT 1,
    sort_order      SMALLINT UNSIGNED DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ── Coupons ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS coupons (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code           VARCHAR(30) NOT NULL UNIQUE,
    type           ENUM('percent','fixed') DEFAULT 'percent',
    value          DECIMAL(10,2) NOT NULL,
    min_order      DECIMAL(10,2) DEFAULT 0,
    max_uses       INT DEFAULT NULL,
    uses_count     INT DEFAULT 0,
    expires_at     TIMESTAMP NULL,
    is_active      TINYINT(1) DEFAULT 1,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ── Newsletter ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS newsletter (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(160) NOT NULL UNIQUE,
    is_active     TINYINT(1) DEFAULT 1,
    subscribed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
--  DONNÉES INITIALES
-- =====================================================

-- Catégories
INSERT INTO categories (name, slug, sort_order) VALUES
('Parfums',       'parfums',      1),
('Brumes',        'brumes',       2),
('Encens & Oud',  'encens-oud',   3),
('Désodorisants', 'desodorisants',4);

-- Produits
INSERT INTO products (category_id, name, slug, description, short_desc, price, compare_price, gender, size, sizes_json, badge, stock, notes_top, notes_heart, notes_base, images_json, video_url, rating_avg, rating_count, sold_count, is_active, is_featured) VALUES
(1,'Oud Royal','oud-royal','Un oud somptueux aux notes boisées et ambrées, véritable signature de l\'Orient. Élaboré à partir des meilleures résines d\'agar wood.','Le roi des ouds, somptueux et envoûtant.',45000,52000,'Unisexe','100ml','["50ml","100ml"]','Bestseller',12,'["Bergamote","Cardamome"]','["Oud","Rose de Damas"]','["Ambre","Musc","Vétiver"]','["https://images.unsplash.com/photo-1592945403244-b3fbafd7f539?w=600&q=80&auto=format&fit=crop"]','https://videos.pexels.com/video-files/3700977/3700977-uhd_2560_1440_25fps.mp4',4.9,87,230,1,1),
(1,'Rose de Dakar','rose-de-dakar','Une rose africaine d\'exception, fraîche et envoûtante. Inspirée des jardins sénégalais au lever du soleil.','Rose africaine fraîche et romantique.',32000,NULL,'Femme','75ml','["30ml","75ml"]','Nouveau',8,'["Rose","Framboise"]','["Jasmin","Pivoine"]','["Patchouli","Musc blanc"]','["https://images.unsplash.com/photo-1541643600914-78b084683702?w=600&q=80&auto=format&fit=crop"]','https://videos.pexels.com/video-files/4065178/4065178-uhd_2560_1440_25fps.mp4',4.8,64,180,1,1),
(1,'Sable d\'Or','sable-dor','La chaleur du désert capturée dans un flacon raffiné. Une fragrance chaude et sensuelle.','La chaleur du désert en flacon.',38000,NULL,'Homme','100ml','["50ml","100ml"]','',5,'["Citron","Poivre"]','["Santal","Géranium"]','["Vanille","Cèdre","Ambre"]','["https://images.unsplash.com/photo-1588514727697-a0e78e3f21d3?w=600&q=80&auto=format&fit=crop"]',NULL,4.7,42,120,1,1),
(1,'Nuit de Lagos','nuit-de-lagos','Mystérieux et séduisant, un parfum pour les nuits africaines. Un accord cuiré et boisé.','Mystérieux, pour les nuits africaines.',29000,NULL,'Unisexe','50ml','["50ml","100ml"]','',15,'["Bergamote","Mandarine"]','["Cuir","Iris"]','["Vétiver","Tabac","Musc"]','["https://images.unsplash.com/photo-1587017539504-67cfbddac569?w=600&q=80&auto=format&fit=crop"]',NULL,4.6,33,95,1,0),
(1,'Ambre Précieux','ambre-precieux','L\'ambre le plus rare sublimé par des épices orientales. Une fragrance somptueuse.','Ambre rare et épices orientales.',52000,65000,'Unisexe','100ml','["50ml","100ml"]','Premium',6,'["Cardamome","Safran"]','["Ambre","Rose ottomane"]','["Benjoin","Encens","Oud blanc"]','["https://images.unsplash.com/photo-1523293182086-7651a899d37f?w=600&q=80&auto=format&fit=crop"]',NULL,5.0,21,48,1,1),
(1,'Fleur d\'Acacia','fleur-acacia','Légèreté et fraîcheur, un souffle printanier africain. Un parfum aérien.','Fraîcheur printanière africaine.',25000,NULL,'Femme','75ml','["30ml","75ml"]','',20,'["Citron","Acacia"]','["Fleur d\'oranger","Magnolia"]','["Musc blanc","Bois de cachemire"]','["https://images.unsplash.com/photo-1547887538-e3a2f32cb1cc?w=600&q=80&auto=format&fit=crop"]',NULL,4.5,58,160,1,0),
(1,'Désert Noir','desert-noir','Un voyage olfactif au cœur des nuits sahariennes. L\'oud noir le plus précieux.','Voyage olfactif saharien.',61000,75000,'Homme','100ml','["50ml","100ml"]','Exclusif',3,'["Encens noir","Poivre fumé"]','["Oud noir","Myrrhe"]','["Bois de gaïac","Ambre noir"]','["https://images.unsplash.com/photo-1583907659850-db5b08e2ee5d?w=600&q=80&auto=format&fit=crop"]','https://videos.pexels.com/video-files/3209828/3209828-uhd_2560_1440_25fps.mp4',4.9,15,32,1,1),
(2,'Brume Dorée','brume-doree','Une brume parfumée légère pour un quotidien sublimé.','Brume légère pour le quotidien.',12000,NULL,'Femme','200ml','["200ml"]','',25,'["Pêche","Fraise"]','["Rose","Pivoine"]','["Musc","Vanille douce"]','["https://images.unsplash.com/photo-1590736969596-c71dbfbf6b9a?w=600&q=80&auto=format&fit=crop"]',NULL,4.4,91,280,1,0),
(3,'Encens Sacré','encens-sacre','Encens naturel aux vertus purifiantes. Purifie l\'atmosphère et apaise l\'esprit.','Encens naturel purificateur.',8000,NULL,'Unisexe','50g','["50g","100g"]','',30,'["Encens","Résine"]','["Oud","Bakhour"]','["Roses séchées","Santal"]','["https://images.unsplash.com/photo-1570194065650-d99fb4d8a609?w=600&q=80&auto=format&fit=crop"]',NULL,4.7,44,195,1,0),
(4,'Air Frais Citrus','air-frais-citrus','Un désodorisant d\'intérieur pétillant et frais.','Désodorisant pétillant aux agrumes.',6500,NULL,'Unisexe','150ml','["150ml","300ml"]','',18,'["Citron","Pamplemousse"]','["Orange","Menthe"]','["Cèdre frais","Musc propre"]','["https://images.unsplash.com/photo-1615634260167-c8cdede054de?w=600&q=80&auto=format&fit=crop"]',NULL,4.3,27,110,1,0);

-- Sliders hero
INSERT INTO sliders (title, subtitle, description, image, button_text, button_url, badge, position, sort_order) VALUES
('L\'Art de la Fragrance Africaine','Maison de Parfums — Depuis 2013','Des fragrances exceptionnelles nées du cœur de l\'Afrique, présentes dans plus de 10 pays.','https://images.unsplash.com/photo-1592945403244-b3fbafd7f539?w=1600&q=80&auto=format&fit=crop','Découvrir','/shop','Nouvelle Collection 2025','left',1),
('Rose de Dakar','Bestseller — Femme','Une rose africaine d\'exception, fraîche et romantique. La signature féminine incontournable.','https://images.unsplash.com/photo-1541643600914-78b084683702?w=1600&q=80&auto=format&fit=crop','Voir le Parfum','/products/rose-de-dakar','Bestseller Femme','left',2),
('Désert Noir','Édition Exclusive','Un oud obscur et envoûtant pour les âmes qui osent l\'extraordinaire.','https://images.unsplash.com/photo-1583907659850-db5b08e2ee5d?w=1600&q=80&auto=format&fit=crop','L\'Exclusivité','/products/desert-noir','Édition Exclusive','center',3),
('Ambre Précieux','Premium — Unisexe','L\'ambre le plus rare sublimé par des épices orientales. Une fragrance somptueuse.','https://images.unsplash.com/photo-1523293182086-7651a899d37f?w=1600&q=80&auto=format&fit=crop','Découvrir','/products/ambre-precieux','Premium','left',4);

-- Coupons
INSERT INTO coupons (code, type, value, min_order) VALUES
('BIENVENUE10','percent',10,0),
('AFRICA20','percent',20,20000),
('FREESHIP','fixed',2000,0),
('LUXE500','fixed',5000,30000);

-- Admin par défaut (mot de passe: Admin2024!)
INSERT INTO users (name, email, password_hash, role) VALUES
('Admin BuyParfum','admin@buyparfum.com','$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','admin');
-- Note: Changez le mot de passe admin après installation!

-- Avis de démonstration
INSERT INTO reviews (product_id, author_name, rating, title, body, is_approved) VALUES
(1,'Aminata D.',5,'Extraordinaire !','L\'Oud Royal est extraordinaire. Un parfum qui vous transporte immédiatement. Je ne peux plus m\'en passer.',1),
(2,'Fatou B.',5,'Ma signature','La Rose de Dakar est devenue ma signature. Emballage magnifique, service impeccable.',1),
(7,'Kofi A.',5,'Chef d\'œuvre','Désert Noir est une œuvre d\'art olfactive. Livraison rapide à Accra.',1);
