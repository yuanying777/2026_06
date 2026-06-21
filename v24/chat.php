<?php
$header_sub = 'AI 채팅';
$initial_query = trim($_GET['q'] ?? '');
require __DIR__ . '/templates/chat.html';
