-- Criar banco de dados com nome modificado
CREATE DATABASE sistema_filmes_v1;

-- Usar o banco de dados
USE sistema_filmes_v1;

-- Criar tabela de usuários
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL,
    senha VARCHAR(255) NOT NULL
);

-- Criar tabela de artistas (removido biografia, email e website)
CREATE TABLE atores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    genero VARCHAR(50),
    pais VARCHAR(50),
    imagem VARCHAR(255)
);

-- Criar tabela de músicas (modificada para incluir link do YouTube e remover campos)
CREATE TABLE filmes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    atores_id INT,
    titulo VARCHAR(100) NOT NULL,
    album VARCHAR(100),
    genero VARCHAR(50),
    youtube_link VARCHAR(255), -- Novo campo para link do YouTube
    letra TEXT,
    imagem_capa VARCHAR(255),
    FOREIGN KEY (atores_id) REFERENCES atores (id)
);

-- Inserir usuário padrão "admin" e senha "123"
INSERT INTO usuarios (usuario, senha) VALUES ('admin', '$2y$12$zw1c2aDgt4HHnAzXc3g3dOV6Mn96Dm2UaSIketIhYe1xmtuaJG6qa');
