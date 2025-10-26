CREATE DATABASE IF NOT EXISTS tabib_beitak CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tabib_beitak;

CREATE TABLE specialties (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL
);

CREATE TABLE diseases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  description TEXT,
  icd_code VARCHAR(50),
  specialty_id INT,
  FOREIGN KEY (specialty_id) REFERENCES specialties(id) ON DELETE SET NULL
);

CREATE TABLE symptoms (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL
);

CREATE TABLE disease_symptom (
  disease_id INT NOT NULL,
  symptom_id INT NOT NULL,
  weight INT DEFAULT 1,
  PRIMARY KEY (disease_id,symptom_id),
  FOREIGN KEY (disease_id) REFERENCES diseases(id) ON DELETE CASCADE,
  FOREIGN KEY (symptom_id) REFERENCES symptoms(id) ON DELETE CASCADE
);

CREATE TABLE treatments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  disease_id INT NOT NULL,
  summary TEXT,
  FOREIGN KEY (disease_id) REFERENCES diseases(id) ON DELETE CASCADE
);

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200),
  email VARCHAR(255) UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE subscriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT,
  plan VARCHAR(50),
  price_egp DECIMAL(10,2),
  starts_at DATETIME,
  ends_at DATETIME,
  status VARCHAR(50),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200),
  email VARCHAR(255),
  subject VARCHAR(255),
  body TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE chats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT,
  channel VARCHAR(50),
  message TEXT,
  is_doctor TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE hospitals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255),
  governorate VARCHAR(255),
  address TEXT,
  phone VARCHAR(100),
  latitude DECIMAL(10,7),
  longitude DECIMAL(10,7)
);

-- عينات بسيطة
INSERT INTO specialties (name) VALUES ('باطنة'),('صدرية'),('أطفال'),('قلبية'),('جلدية');
INSERT INTO symptoms (name) VALUES ('حمى'),('سعال'),('صداع'),('دوخة'),('إسهال');
INSERT INTO diseases (name,description,icd_code,specialty_id) VALUES
('انفلونزا','التهاب فيروسي يسبب حمى وسعال','J10',1),
('صداع توتري','ألم في الرأس مرتبط بالضغط','G44',3);
INSERT INTO disease_symptom (disease_id,symptom_id,weight) VALUES (1,1,3),(1,2,2),(2,3,2);
INSERT INTO treatments (disease_id,summary) VALUES (1,'راحة وسوائل ومضادات أعراض'),(2,'تمارين استرخاء ومسكنات خفيفة');

INSERT INTO hospitals (name,governorate,address,phone,latitude,longitude) VALUES
('مستشفى عام القاهرة','القاهرة','شارع عام، القاهرة','0123456789',30.0444,31.2357),
('مستشفى الجيزة','الجيزة','عنوان الجيزة','0123456790',30.0081,31.2109);
