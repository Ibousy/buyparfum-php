# BuyParfum — Installation PHP + MySQL

## 🗂️ Structure du Projet

```
buyparfum-php/
├── index.php                  ← Router principal (point d'entrée unique)
├── .htaccess                  ← Configuration Apache (rewrite, sécurité)
├── install.sql                ← Script SQL (créer et peupler la BDD)
├── README.md                  ← Ce fichier
│
├── config/
│   └── database.php           ← Connexion PDO + helpers API
│
├── api/
│   ├── products.php           ← GET/POST produits + avis
│   ├── cart.php               ← GET/POST/PUT/DELETE panier
│   ├── auth.php               ← Register / Login / Logout / Profile
│   ├── orders.php             ← Commandes + items
│   └── misc.php               ← Catégories, sliders, coupons, newsletter, wishlist
│
└── public/
    └── index.html             ← Application SPA (même design noir & blanc)
```

---

## 🚀 Installation Rapide (XAMPP / WAMP / Laravel Valet)

### 1. Prérequis
- PHP 8.0+
- MySQL 5.7+ ou MariaDB 10.3+
- Apache avec `mod_rewrite` activé
- Optionnel : Composer (non requis ici)

### 2. Créer la base de données

```bash
mysql -u root -p < install.sql
```

Ou via phpMyAdmin :
1. Créer une base `buyparfum`
2. Importer le fichier `install.sql`

### 3. Configurer la connexion

Éditez `config/database.php` ou utilisez des variables d'environnement :

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'buyparfum');
define('DB_USER', 'root');       // ← Votre utilisateur MySQL
define('DB_PASS', '');           // ← Votre mot de passe MySQL
define('APP_URL', 'http://localhost:8080');
```

Ou via variables d'environnement (`.env` ou variables système) :
```
DB_HOST=localhost
DB_NAME=buyparfum
DB_USER=root
DB_PASS=VotreMotDePasse
APP_URL=http://votre-domaine.com
```

### 4. Déployer le projet

**Avec XAMPP** :
```
Copiez le dossier dans : C:\xampp\htdocs\buyparfum\
Accédez à : http://localhost/buyparfum/
```

**Avec PHP Built-in Server (développement)** :
```bash
cd buyparfum-php/
php -S localhost:8080 index.php
```
Puis ouvrez : http://localhost:8080

**Avec Apache** :
- Pointez le VirtualHost vers le dossier `buyparfum-php/`
- Assurez-vous que `mod_rewrite` est activé
- `AllowOverride All` dans la config Apache

### 5. Vérification

Testez que l'API répond :
```
http://localhost:8080/api/products
http://localhost:8080/api/categories
http://localhost:8080/api/sliders
```

---

## 🔑 Compte Admin par défaut

| Champ      | Valeur                    |
|------------|---------------------------|
| Email      | admin@buyparfum.com       |
| Mot de passe | *(voir note ci-dessous)* |

> ⚠️ Le hash dans `install.sql` correspond au mot de passe `password`.
> **Changez-le immédiatement en production** via `PUT /api/auth/password`.

---

## 🛒 Codes Promo inclus

| Code         | Réduction                     |
|--------------|-------------------------------|
| BIENVENUE10  | -10% sur toute commande       |
| AFRICA20     | -20% (min ₦20 000)           |
| FREESHIP     | Livraison gratuite (−₦2 000) |
| LUXE500      | -₦5 000 (min ₦30 000)       |

---

## 📡 API Endpoints

### Produits
| Méthode | Route                          | Description                     |
|---------|--------------------------------|---------------------------------|
| GET     | `/api/products`                | Liste avec filtres + pagination |
| GET     | `/api/products?featured=1`     | Produits mis en avant           |
| GET     | `/api/products?category=slug`  | Par catégorie                   |
| GET     | `/api/products?gender=Femme`   | Par genre                       |
| GET     | `/api/products?search=oud`     | Recherche textuelle             |
| GET     | `/api/products?sort=price_asc` | Tri (price_asc, rating, etc.)   |
| GET     | `/api/products/{slug}`         | Détail produit + avis           |
| POST    | `/api/products/{slug}/reviews` | Soumettre un avis               |

### Panier (Header requis: `X-Session-Id`)
| Méthode | Route       | Description                    |
|---------|-------------|--------------------------------|
| GET     | `/api/cart` | Voir le panier                 |
| POST    | `/api/cart` | Ajouter un article             |
| PUT     | `/api/cart` | Modifier la quantité           |
| DELETE  | `/api/cart` | Supprimer un article / vider   |

### Authentification
| Méthode | Route                    | Description          |
|---------|--------------------------|----------------------|
| POST    | `/api/auth/register`     | Créer un compte      |
| POST    | `/api/auth/login`        | Se connecter         |
| POST    | `/api/auth/logout`       | Se déconnecter       |
| GET     | `/api/auth/me`           | Profil (auth requis) |
| PUT     | `/api/auth/profile`      | Modifier profil      |
| PUT     | `/api/auth/password`     | Changer mot de passe |

### Commandes (auth requis)
| Méthode | Route                         | Description        |
|---------|-------------------------------|--------------------|
| GET     | `/api/orders`                 | Mes commandes      |
| POST    | `/api/orders`                 | Passer commande    |
| GET     | `/api/orders/{id}`            | Détail commande    |
| PUT     | `/api/orders/{id}/status`     | Modifier statut    |
| POST    | `/api/orders/{id}/cancel`     | Annuler commande   |

### Divers
| Méthode | Route              | Description              |
|---------|--------------------|--------------------------|
| GET     | `/api/categories`  | Liste des catégories     |
| GET     | `/api/sliders`     | Slides hero carousel     |
| POST    | `/api/coupon`      | Valider un code promo    |
| POST    | `/api/newsletter`  | Inscription newsletter   |
| GET     | `/api/wishlist`    | Favoris (auth)           |
| POST    | `/api/wishlist`    | Toggle favori (auth)     |

---

## 🗃️ Base de Données (12 tables)

| Table          | Description                           |
|----------------|---------------------------------------|
| `categories`   | Catégories de produits                |
| `products`     | Produits (10 préchargés)              |
| `users`        | Comptes clients + admin               |
| `auth_tokens`  | Tokens d'authentification (30 jours) |
| `orders`       | Commandes                             |
| `order_items`  | Articles des commandes               |
| `cart_items`   | Panier (session-based)               |
| `reviews`      | Avis clients (modération)            |
| `wishlists`    | Favoris par utilisateur              |
| `sliders`      | Slides du carousel hero              |
| `coupons`      | Codes promo                          |
| `newsletter`   | Abonnés newsletter                   |

---

## 🔧 Dépannage

### Page blanche
- Vérifiez que PHP 8.0+ est installé : `php -v`
- Activez `display_errors` temporairement dans `config/database.php`

### Erreur 500
- Vérifiez les droits sur les fichiers (755 pour dossiers, 644 pour fichiers)
- Vérifiez que `mod_rewrite` est activé

### API non trouvée (404)
- Vérifiez que `.htaccess` est bien en place
- Vérifiez `AllowOverride All` dans Apache
- Avec PHP built-in server, utilisez : `php -S localhost:8080 index.php`

### Erreur de base de données
- Vérifiez les paramètres dans `config/database.php`
- Testez la connexion : `mysql -h localhost -u root -p buyparfum`

### Images non affichées
- Les images viennent d'Unsplash (internet requis)
- En prod, hébergez vos propres images et mettez à jour `images_json` dans la BDD

---

## 🌐 Déploiement en Production

1. Modifiez `config/database.php` avec vos vrais identifiants
2. Changez `APP_URL` pour votre domaine
3. Désactivez `display_errors` en PHP
4. Générez un vrai `JWT_SECRET` aléatoire
5. Pour PayPal : remplacez `client-id=sb` par votre vrai Client ID
6. Configurez HTTPS (SSL)

```bash
# Générer un secret sécurisé
php -r "echo bin2hex(random_bytes(32));"
```

---

## 📞 Support

- **Email** : infos@buyparfum.com
- **Tel** : +220 529 1888
- **Site** : www.buyparfum.com

---

*BuyParfum LLC — Maison de Parfums de Luxe depuis 2013*
