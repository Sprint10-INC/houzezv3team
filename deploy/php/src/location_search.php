<?php
declare(strict_types=1);

/**
 * Sub-rotina: Busca Territorial Hierárquica
 * Estado / Cidade / Zona / Distrito (96 oficiais PMSP) / Bairro / Rua / CEP (50 Faixas SP)
 * Endpoint JSON: /api/localidades
 */

function hz_loc_norm(string $v): string {
    $s = mb_strtolower(trim($v), 'UTF-8');
    $map = [
        'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n',"'"=>'',"’"=>'',
    ];
    $s = strtr($s, $map);
    $s = (string) preg_replace('/[^a-z0-9\s\/\-]+/', ' ', $s);
    return trim((string) preg_replace('/\s+/', ' ', $s));
}

function hz_format_cep(int $num): string {
    $d = str_pad((string) max(0, min(99999999, $num)), 8, '0', STR_PAD_LEFT);
    return substr($d, 0, 5) . '-' . substr($d, 5, 3);
}

function hz_sp_distritos_oficiais(): array {
    return [
        // Centro — Sé (8)
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Bela Vista'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Bom Retiro'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Cambuci'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Consolação'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Liberdade'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'República'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Santa Cecília'],
        ['zona'=>'Centro','subprefeitura'=>'Sé','distrito'=>'Sé'],
        // Zona Leste — 11 Subprefeituras (33)
        ['zona'=>'Zona Leste','subprefeitura'=>'Aricanduva/Formosa/Carrão','distrito'=>'Aricanduva'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Aricanduva/Formosa/Carrão','distrito'=>'Carrão'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Aricanduva/Formosa/Carrão','distrito'=>'Vila Formosa'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Cidade Tiradentes','distrito'=>'Cidade Tiradentes'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Ermelino Matarazzo','distrito'=>'Ermelino Matarazzo'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Ermelino Matarazzo','distrito'=>'Ponte Rasa'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Guaianases','distrito'=>'Guaianases'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Guaianases','distrito'=>'Lajeado'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Itaim Paulista','distrito'=>'Itaim Paulista'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Itaim Paulista','distrito'=>'Vila Curuçá'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Itaquera','distrito'=>'Cidade Líder'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Itaquera','distrito'=>'Itaquera'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Itaquera','distrito'=>'José Bonifácio'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Itaquera','distrito'=>'Parque do Carmo'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Mooca','distrito'=>'Água Rasa'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Mooca','distrito'=>'Belém'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Mooca','distrito'=>'Brás'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Mooca','distrito'=>'Moóca'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Mooca','distrito'=>'Pari'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Mooca','distrito'=>'Tatuapé'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Penha','distrito'=>'Artur Alvim'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Penha','distrito'=>'Cangaíba'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Penha','distrito'=>'Penha'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Penha','distrito'=>'Vila Matilde'],
        ['zona'=>'Zona Leste','subprefeitura'=>'São Mateus','distrito'=>'Iguatemi'],
        ['zona'=>'Zona Leste','subprefeitura'=>'São Mateus','distrito'=>'São Mateus'],
        ['zona'=>'Zona Leste','subprefeitura'=>'São Mateus','distrito'=>'São Rafael'],
        ['zona'=>'Zona Leste','subprefeitura'=>'São Miguel','distrito'=>'Jardim Helena'],
        ['zona'=>'Zona Leste','subprefeitura'=>'São Miguel','distrito'=>'São Miguel'],
        ['zona'=>'Zona Leste','subprefeitura'=>'São Miguel','distrito'=>'Vila Jacuí'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Vila Prudente/Sapopemba','distrito'=>'São Lucas'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Vila Prudente/Sapopemba','distrito'=>'Sapopemba'],
        ['zona'=>'Zona Leste','subprefeitura'=>'Vila Prudente/Sapopemba','distrito'=>'Vila Prudente'],
        // Zona Norte — 7 Subprefeituras (18)
        ['zona'=>'Zona Norte','subprefeitura'=>'Casa Verde/Cachoeirinha','distrito'=>'Cachoeirinha'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Casa Verde/Cachoeirinha','distrito'=>'Casa Verde'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Casa Verde/Cachoeirinha','distrito'=>'Limão'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Freguesia/Brasilândia','distrito'=>'Brasilândia'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Freguesia/Brasilândia','distrito'=>'Freguesia do Ó'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Jaçanã/Tremembé','distrito'=>'Jaçanã'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Jaçanã/Tremembé','distrito'=>'Tremembé'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Perus','distrito'=>'Anhanguera'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Perus','distrito'=>'Perus'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Pirituba','distrito'=>'Jaraguá'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Pirituba','distrito'=>'Pirituba'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Pirituba','distrito'=>'São Domingos'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Santana/Tucuruvi','distrito'=>'Mandaqui'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Santana/Tucuruvi','distrito'=>'Santana'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Santana/Tucuruvi','distrito'=>'Tucuruvi'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Vila Maria/Vila Guilherme','distrito'=>'Vila Guilherme'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Vila Maria/Vila Guilherme','distrito'=>'Vila Maria'],
        ['zona'=>'Zona Norte','subprefeitura'=>'Vila Maria/Vila Guilherme','distrito'=>'Vila Medeiros'],
        // Zona Oeste — 3 Subprefeituras (15)
        ['zona'=>'Zona Oeste','subprefeitura'=>'Butantã','distrito'=>'Butantã'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Butantã','distrito'=>'Morumbi'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Butantã','distrito'=>'Raposo Tavares'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Butantã','distrito'=>'Rio Pequeno'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Butantã','distrito'=>'Vila Sônia'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Lapa','distrito'=>'Barra Funda'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Lapa','distrito'=>'Jaguara'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Lapa','distrito'=>'Jaguaré'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Lapa','distrito'=>'Lapa'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Lapa','distrito'=>'Perdizes'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Lapa','distrito'=>'Vila Leopoldina'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Pinheiros','distrito'=>'Alto de Pinheiros'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Pinheiros','distrito'=>'Itaim Bibi'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Pinheiros','distrito'=>'Jardim Paulista'],
        ['zona'=>'Zona Oeste','subprefeitura'=>'Pinheiros','distrito'=>'Pinheiros'],
        // Zona Sul — 9 Subprefeituras (22)
        ['zona'=>'Zona Sul','subprefeitura'=>'Campo Limpo','distrito'=>'Campo Limpo'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Campo Limpo','distrito'=>'Capão Redondo'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Campo Limpo','distrito'=>'Vila Andrade'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Capela do Socorro','distrito'=>'Cidade Dutra'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Capela do Socorro','distrito'=>'Grajaú'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Capela do Socorro','distrito'=>'Socorro'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Cidade Ademar','distrito'=>'Cidade Ademar'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Cidade Ademar','distrito'=>'Pedreira'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Ipiranga','distrito'=>'Cursino'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Ipiranga','distrito'=>'Ipiranga'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Ipiranga','distrito'=>'Sacomã'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Jabaquara','distrito'=>'Jabaquara'],
        ['zona'=>'Zona Sul','subprefeitura'=>"M'Boi Mirim",'distrito'=>'Jardim Ângela'],
        ['zona'=>'Zona Sul','subprefeitura'=>"M'Boi Mirim",'distrito'=>'Jardim São Luís'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Parelheiros','distrito'=>'Marsilac'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Parelheiros','distrito'=>'Parelheiros'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Santo Amaro','distrito'=>'Campo Belo'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Santo Amaro','distrito'=>'Campo Grande'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Santo Amaro','distrito'=>'Santo Amaro'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Vila Mariana','distrito'=>'Moema'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Vila Mariana','distrito'=>'Saúde'],
        ['zona'=>'Zona Sul','subprefeitura'=>'Vila Mariana','distrito'=>'Vila Mariana'],
    ];
}

function hz_sp_faixas_cep(): array {
    return [
        // Centro (6)
        ['zona_cep'=>'Centro','inicio'=>'01000-000','fim'=>'01099-999','inicio_num'=>1000000,'fim_num'=>1099999,'bairros'=>['Sé','Santa Efigênia','República','Centro'],'distritos'=>['Sé','República']],
        ['zona_cep'=>'Centro','inicio'=>'01100-000','fim'=>'01199-999','inicio_num'=>1100000,'fim_num'=>1199999,'bairros'=>['Barra Funda','Bom Retiro','Luz','Ponte Pequena'],'distritos'=>['Barra Funda','Bom Retiro']],
        ['zona_cep'=>'Centro','inicio'=>'01200-000','fim'=>'01299-999','inicio_num'=>1200000,'fim_num'=>1299999,'bairros'=>['Santa Cecília','Pacaembu','Sumaré','Higienópolis','Consolação'],'distritos'=>['Santa Cecília','Consolação','Perdizes']],
        ['zona_cep'=>'Centro','inicio'=>'01300-000','fim'=>'01399-999','inicio_num'=>1300000,'fim_num'=>1399999,'bairros'=>['Consolação','Bela Vista','Paraíso'],'distritos'=>['Consolação','Bela Vista','Vila Mariana']],
        ['zona_cep'=>'Centro','inicio'=>'01400-000','fim'=>'01499-999','inicio_num'=>1400000,'fim_num'=>1499999,'bairros'=>['Cerqueira César','Jardim Paulista','Jardim América','Jardim Europa','Jardins'],'distritos'=>['Jardim Paulista','Pinheiros']],
        ['zona_cep'=>'Centro','inicio'=>'01500-000','fim'=>'01599-999','inicio_num'=>1500000,'fim_num'=>1599999,'bairros'=>['Liberdade','Cambuci','Aclimação','Vila Monumento','Jardim da Glória'],'distritos'=>['Liberdade','Cambuci','Vila Mariana']],
        // Zona Norte (10)
        ['zona_cep'=>'Zona Norte','inicio'=>'02000-000','fim'=>'02099-999','inicio_num'=>2000000,'fim_num'=>2099999,'bairros'=>['Santana','Carandiru','Vila Guilherme','Jardim São Paulo'],'distritos'=>['Santana','Vila Guilherme']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02100-000','fim'=>'02199-999','inicio_num'=>2100000,'fim_num'=>2199999,'bairros'=>['Vila Maria','Parque Novo Mundo','Jardim Japão'],'distritos'=>['Vila Maria']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02200-000','fim'=>'02299-999','inicio_num'=>2200000,'fim_num'=>2299999,'bairros'=>['Tucuruvi','Jaçanã','Parque Edu Chaves','Vila Medeiros','Vila Ede'],'distritos'=>['Tucuruvi','Jaçanã','Vila Medeiros']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02300-000','fim'=>'02399-999','inicio_num'=>2300000,'fim_num'=>2399999,'bairros'=>['Jardim Tremembé','Barro Branco','Água Fria'],'distritos'=>['Tremembé','Tucuruvi','Santana']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02400-000','fim'=>'02499-999','inicio_num'=>2400000,'fim_num'=>2499999,'bairros'=>['Mandaqui','Imirim','Lauzane Paulista','Santa Teresinha','Santana'],'distritos'=>['Mandaqui','Santana']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02500-000','fim'=>'02599-999','inicio_num'=>2500000,'fim_num'=>2599999,'bairros'=>['Casa Verde','Parque Peruche'],'distritos'=>['Casa Verde']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02600-000','fim'=>'02699-999','inicio_num'=>2600000,'fim_num'=>2699999,'bairros'=>['Vila Nova Cachoeirinha','Jardim Peri Peri'],'distritos'=>['Cachoeirinha']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02700-000','fim'=>'02799-999','inicio_num'=>2700000,'fim_num'=>2799999,'bairros'=>['Limão','Nossa Senhora do Ó','Itaberaba'],'distritos'=>['Limão','Freguesia do Ó']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02800-000','fim'=>'02899-999','inicio_num'=>2800000,'fim_num'=>2899999,'bairros'=>['Brasilândia','Morro Grande'],'distritos'=>['Brasilândia']],
        ['zona_cep'=>'Zona Norte','inicio'=>'02900-000','fim'=>'02999-999','inicio_num'=>2900000,'fim_num'=>2999999,'bairros'=>['Freguesia do Ó','Pirituba','Piqueri'],'distritos'=>['Freguesia do Ó','Pirituba']],
        // Zona Leste (15)
        ['zona_cep'=>'Zona Leste','inicio'=>'03000-000','fim'=>'03099-999','inicio_num'=>3000000,'fim_num'=>3099999,'bairros'=>['Belenzinho','Brás','Belém','Pari','Canindé','Catumbi','Parque São Jorge'],'distritos'=>['Belém','Brás','Pari','Tatuapé']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03100-000','fim'=>'03199-999','inicio_num'=>3100000,'fim_num'=>3199999,'bairros'=>['Mooca','Alto da Mooca','Vila Prudente','Água Rasa','Quarta Parada','Parque Mooca','Vila Zelina'],'distritos'=>['Moóca','Vila Prudente','Água Rasa']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03200-000','fim'=>'03299-999','inicio_num'=>3200000,'fim_num'=>3299999,'bairros'=>['Vila Ema','Parque São Lucas','Vila Alpina','Sapopemba'],'distritos'=>['São Lucas','Vila Prudente','Sapopemba']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03300-000','fim'=>'03399-999','inicio_num'=>3300000,'fim_num'=>3399999,'bairros'=>['Tatuapé','Vila Formosa','Jardim Colorado','Vila Gomes Cardim','Jardim Anália Franco'],'distritos'=>['Tatuapé','Vila Formosa','Água Rasa']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03400-000','fim'=>'03499-999','inicio_num'=>3400000,'fim_num'=>3499999,'bairros'=>['Vila Carrão','Carrãozinho'],'distritos'=>['Carrão','Aricanduva']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03500-000','fim'=>'03599-999','inicio_num'=>3500000,'fim_num'=>3599999,'bairros'=>['Vila Matilde','Cidade Patriarca','Artur Alvim'],'distritos'=>['Vila Matilde','Artur Alvim']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03600-000','fim'=>'03699-999','inicio_num'=>3600000,'fim_num'=>3699999,'bairros'=>['Penha','Vila Esperança','Vila Ré','Cidade A. E. Carvalho'],'distritos'=>['Penha','Artur Alvim']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03700-000','fim'=>'03799-999','inicio_num'=>3700000,'fim_num'=>3799999,'bairros'=>['Cangaíba','Engenho Goulart','Ponte Rasa'],'distritos'=>['Cangaíba','Ponte Rasa']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03800-000','fim'=>'03899-999','inicio_num'=>3800000,'fim_num'=>3899999,'bairros'=>['Ermelino Matarazzo','Vila Paranaguá'],'distritos'=>['Ermelino Matarazzo']],
        ['zona_cep'=>'Zona Leste','inicio'=>'03900-000','fim'=>'03999-999','inicio_num'=>3900000,'fim_num'=>3999999,'bairros'=>['São Mateus','Iguaçu'],'distritos'=>['São Mateus','Sapopemba']],
        ['zona_cep'=>'Zona Leste','inicio'=>'08000-000','fim'=>'08099-999','inicio_num'=>8000000,'fim_num'=>8099999,'bairros'=>['São Miguel Paulista','Vila Jacuí','Jardim Helena'],'distritos'=>['São Miguel','Vila Jacuí','Jardim Helena']],
        ['zona_cep'=>'Zona Leste','inicio'=>'08100-000','fim'=>'08199-999','inicio_num'=>8100000,'fim_num'=>8199999,'bairros'=>['Itaim Paulista','Vila Curuçá'],'distritos'=>['Itaim Paulista','Vila Curuçá']],
        ['zona_cep'=>'Zona Leste','inicio'=>'08200-000','fim'=>'08299-999','inicio_num'=>8200000,'fim_num'=>8299999,'bairros'=>['Itaquera','Cidade Líder','José Bonifácio','Parque do Carmo'],'distritos'=>['Itaquera','Cidade Líder','José Bonifácio','Parque do Carmo']],
        ['zona_cep'=>'Zona Leste','inicio'=>'08300-000','fim'=>'08399-999','inicio_num'=>8300000,'fim_num'=>8399999,'bairros'=>['São Mateus','São Rafael','Iguatemi'],'distritos'=>['São Mateus','São Rafael','Iguatemi']],
        ['zona_cep'=>'Zona Leste','inicio'=>'08400-000','fim'=>'08499-999','inicio_num'=>8400000,'fim_num'=>8499999,'bairros'=>['Guaianases','Lajeado','Cidade Tiradentes'],'distritos'=>['Guaianases','Lajeado','Cidade Tiradentes']],
        // Zona Sul (10)
        ['zona_cep'=>'Zona Sul','inicio'=>'04000-000','fim'=>'04099-999','inicio_num'=>4000000,'fim_num'=>4099999,'bairros'=>['Vila Mariana','Vila Clementino','Paraíso','Indianópolis','Moema','Planalto Paulista','Mirandópolis'],'distritos'=>['Vila Mariana','Moema','Saúde']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04100-000','fim'=>'04199-999','inicio_num'=>4100000,'fim_num'=>4199999,'bairros'=>['Jardim Glória','Saúde','Água Funda','Vila Mercês','Vila Liviero'],'distritos'=>['Saúde','Cursino','Vila Mariana']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04200-000','fim'=>'04299-999','inicio_num'=>4200000,'fim_num'=>4299999,'bairros'=>['Ipiranga','Vila Carioca','Sacomã','Moinho Velho','São João Clímaco'],'distritos'=>['Ipiranga','Sacomã']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04300-000','fim'=>'04399-999','inicio_num'=>4300000,'fim_num'=>4399999,'bairros'=>['Jabaquara','Jardim Aeroporto','Vila Santa Catarina','Vila Guarani','Vila Mascote'],'distritos'=>['Jabaquara','Campo Belo']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04400-000','fim'=>'04499-999','inicio_num'=>4400000,'fim_num'=>4499999,'bairros'=>['Cidade Ademar','Pedreira','Jardim Miriam','Americanópolis'],'distritos'=>['Cidade Ademar','Pedreira']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04500-000','fim'=>'04599-999','inicio_num'=>4500000,'fim_num'=>4599999,'bairros'=>['Brooklin Novo','Brooklin','Itaim Bibi','Vila Olímpia','Moema','Vila Nova Conceição'],'distritos'=>['Itaim Bibi','Moema']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04600-000','fim'=>'04699-999','inicio_num'=>4600000,'fim_num'=>4699999,'bairros'=>['Brooklin Paulista','Campo Belo','Aeroporto','Cidade Ademar','Campo Grande','Jurubatuba','Chácara Flora','Chácara Monte Alegre'],'distritos'=>['Campo Belo','Campo Grande','Santo Amaro']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04700-000','fim'=>'04799-999','inicio_num'=>4700000,'fim_num'=>4799999,'bairros'=>['Santo Amaro','Chácara Santo Antônio','Granja Julieta','Socorro','Veleiros','Interlagos','Alto da Boa Vista'],'distritos'=>['Santo Amaro','Socorro']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04800-000','fim'=>'04899-999','inicio_num'=>4800000,'fim_num'=>4899999,'bairros'=>['Cidade Dutra','Rio Bonito','Parque Grajaú','Parelheiros'],'distritos'=>['Cidade Dutra','Grajaú','Parelheiros','Marsilac']],
        ['zona_cep'=>'Zona Sul','inicio'=>'04900-000','fim'=>'04999-999','inicio_num'=>4900000,'fim_num'=>4999999,'bairros'=>['Guarapiranga','Capela do Socorro','Jardim Ângela','Jardim São Luís'],'distritos'=>['Socorro','Jardim Ângela','Jardim São Luís']],
        // Zona Oeste (9)
        ['zona_cep'=>'Zona Oeste','inicio'=>'05000-000','fim'=>'05099-999','inicio_num'=>5000000,'fim_num'=>5099999,'bairros'=>['Lapa','Perdizes','Água Branca','Alto da Lapa','Vila Anastácia','Pompéia','Vila Romana'],'distritos'=>['Lapa','Perdizes','Barra Funda']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05100-000','fim'=>'05199-999','inicio_num'=>5100000,'fim_num'=>5199999,'bairros'=>['Vila Jaguara','Pirituba','Parque São Domingos'],'distritos'=>['Jaguara','Pirituba','São Domingos']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05200-000','fim'=>'05299-999','inicio_num'=>5200000,'fim_num'=>5299999,'bairros'=>['Jaraguá','Perus','Anhanguera'],'distritos'=>['Jaraguá','Perus','Anhanguera']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05300-000','fim'=>'05399-999','inicio_num'=>5300000,'fim_num'=>5399999,'bairros'=>['Vila Leopoldina','Ceasa','Jaguaré','Rio Pequeno','Vila Hamburguesa','Vila Remédios'],'distritos'=>['Vila Leopoldina','Jaguaré','Rio Pequeno']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05400-000','fim'=>'05499-999','inicio_num'=>5400000,'fim_num'=>5499999,'bairros'=>['Pinheiros','Vila Madalena','Alto de Pinheiros'],'distritos'=>['Pinheiros','Alto de Pinheiros']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05500-000','fim'=>'05599-999','inicio_num'=>5500000,'fim_num'=>5599999,'bairros'=>['Butantã','Caxingui','Cidade Universitária (USP)','Jardim Peri-Peri','Jardim Bonfiglioli'],'distritos'=>['Butantã','Raposo Tavares','Rio Pequeno']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05600-000','fim'=>'05699-999','inicio_num'=>5600000,'fim_num'=>5699999,'bairros'=>['Cidade Jardim','Morumbi','Vila Sônia','Jardim Guedala','Jardim Leonor','Real Parque'],'distritos'=>['Morumbi','Vila Sônia','Vila Andrade']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05700-000','fim'=>'05799-999','inicio_num'=>5700000,'fim_num'=>5799999,'bairros'=>['Campo Limpo','Pirajuçara','Vila Andrade'],'distritos'=>['Campo Limpo','Vila Andrade']],
        ['zona_cep'=>'Zona Oeste','inicio'=>'05800-000','fim'=>'05899-999','inicio_num'=>5800000,'fim_num'=>5899999,'bairros'=>['Capão Redondo','Vila Das Belezas','Jardim São Luís'],'distritos'=>['Capão Redondo','Jardim São Luís']],
    ];
}

function hz_sp_bairro_aliases(): array {
    return [
        'jardins'=>'Jardim Paulista','jardim america'=>'Jardim Paulista','jardim europa'=>'Jardim Paulista','cerqueira cesar'=>'Jardim Paulista',
        'vila nova conceicao'=>'Moema','indianopolis'=>'Moema','moema passaros'=>'Moema','moema indios'=>'Moema',
        'brooklin'=>'Itaim Bibi','brooklin novo'=>'Itaim Bibi','brooklin velho'=>'Santo Amaro','brooklin paulista'=>'Campo Belo','vila olimpia'=>'Itaim Bibi',
        'higienopolis'=>'Consolação','pacaembu'=>'Consolação','sumare'=>'Perdizes','pompeia'=>'Perdizes','vila pompeia'=>'Perdizes',
        'agua branca'=>'Barra Funda','vila madalena'=>'Pinheiros','paraiso'=>'Vila Mariana','vila clementino'=>'Vila Mariana',
        'aclimacao'=>'Liberdade','alto de santana'=>'Santana','carandiru'=>'Santana','jardim sao paulo'=>'Santana',
        'jardim analia franco'=>'Vila Formosa','analia franco'=>'Vila Formosa','belenzinho'=>'Belém','mooca'=>'Moóca','alto da mooca'=>'Moóca',
        'vila carrao'=>'Carrão','chacara santo antonio'=>'Santo Amaro','granja julieta'=>'Santo Amaro','alto da boa vista'=>'Santo Amaro',
        'interlagos'=>'Socorro','real parque'=>'Morumbi','cidade jardim'=>'Morumbi','panamby'=>'Vila Andrade','centro'=>'Sé',
    ];
}

function hz_normalize_zona(string $raw): ?string {
    $n = hz_loc_norm($raw);
    if ($n === '' || $n === 'todas' || $n === 'todos') return null;
    if ($n === 'centro' || $n === 'zona central' || $n === 'regiao central') return 'Centro';
    if ($n === 'zona norte' || $n === 'norte' || $n === 'zn') return 'Zona Norte';
    if ($n === 'zona sul' || $n === 'sul' || $n === 'zs') return 'Zona Sul';
    if ($n === 'zona leste' || $n === 'leste' || $n === 'zl') return 'Zona Leste';
    if ($n === 'zona oeste' || $n === 'oeste' || $n === 'zo') return 'Zona Oeste';
    return null;
}

function hz_parse_cep_query(string $raw): ?array {
    $clean = trim($raw);
    if ($clean === '' || preg_match('/[a-zA-Z]{4,}/', str_ireplace(['ate', 'até', 'cep'], '', $clean))) {
        return null;
    }
    $cleanNoPrefix = trim((string) preg_replace('/^cep\s*:?\s*/iu', '', $clean));
    if ($cleanNoPrefix === '') return null;

    $kind = 'prefix';
    $minNum = 0;
    $maxNum = 0;

    if (preg_match('/^\s*(\d{3,5}(?:-?\d{0,3})?)\s*(?:a|ate|até|\.\.|\/|\s+-\s+|\s+–\s+|(?<=\d{8})\s*[-–]\s*)\s*(\d{3,5}(?:-?\d{0,3})?)\s*$/iu', $cleanNoPrefix, $m)) {
        $d1 = (string) preg_replace('/\D+/', '', $m[1]);
        $d2 = (string) preg_replace('/\D+/', '', $m[2]);
        if (strlen($d1) < 3 || strlen($d2) < 3) return null;
        $aMin = (int) str_pad(substr($d1, 0, 8), 8, '0', STR_PAD_RIGHT);
        $bMax = (int) str_pad(substr($d2, 0, 8), 8, '9', STR_PAD_RIGHT);
        $aMax = (int) str_pad(substr($d1, 0, 8), 8, '9', STR_PAD_RIGHT);
        $bMin = (int) str_pad(substr($d2, 0, 8), 8, '0', STR_PAD_RIGHT);
        $minNum = min($aMin, $bMin);
        $maxNum = max($aMax, $bMax);
        $kind = 'range';
    } else {
        $digits = (string) preg_replace('/\D+/', '', $cleanNoPrefix);
        if (strlen($digits) < 3 || strlen($digits) > 8) return null;
        if (!preg_match('/^[\d\-\.\s]+$/', $cleanNoPrefix)) return null;
        if (strlen($digits) === 8) {
            $minNum = (int) $digits;
            $maxNum = (int) $digits;
            $kind = 'exact';
        } else {
            $minNum = (int) str_pad($digits, 8, '0', STR_PAD_RIGHT);
            $maxNum = (int) str_pad($digits, 8, '9', STR_PAD_RIGHT);
            $kind = 'prefix';
        }
    }

    $faixas = [];
    $zonas = [];
    $distritos = [];
    $bairros = [];
    foreach (hz_sp_faixas_cep() as $f) {
        if ($f['inicio_num'] <= $maxNum && $f['fim_num'] >= $minNum) {
            $faixas[] = $f;
            $zonas[$f['zona_cep']] = true;
            foreach ($f['distritos'] as $d) $distritos[$d] = true;
            foreach ($f['bairros'] as $b) $bairros[$b] = true;
        }
    }

    $minFmt = hz_format_cep($minNum);
    $maxFmt = hz_format_cep($maxNum);
    $label = $kind === 'exact' ? "CEP {$minFmt}" : "Faixa {$minFmt} a {$maxFmt}";

    return [
        'kind' => $kind,
        'min_num' => $minNum,
        'max_num' => $maxNum,
        'min_fmt' => $minFmt,
        'max_fmt' => $maxFmt,
        'label' => $label,
        'faixas' => $faixas,
        'zonas' => array_keys($zonas),
        'distritos' => array_keys($distritos),
        'bairros' => array_keys($bairros),
    ];
}

function hz_resolve_distrito_scope(string $distrito): array {
    $normTarget = hz_loc_norm($distrito);
    $bairros = [$distrito];
    $cepRanges = [];
    foreach (hz_sp_bairro_aliases() as $alias => $officialDist) {
        if (hz_loc_norm($officialDist) === $normTarget) {
            $bairros[] = $alias;
        }
    }
    foreach (hz_sp_faixas_cep() as $f) {
        foreach ($f['distritos'] as $d) {
            if (hz_loc_norm($d) === $normTarget) {
                $cepRanges[] = [$f['inicio_num'], $f['fim_num']];
                foreach ($f['bairros'] as $b) {
                    if (hz_loc_norm($b) === $normTarget || isset(hz_sp_bairro_aliases()[hz_loc_norm($b)]) && hz_loc_norm(hz_sp_bairro_aliases()[hz_loc_norm($b)]) === $normTarget) {
                        $bairros[] = $b;
                    }
                }
            }
        }
    }
    return ['bairros' => array_values(array_unique($bairros)), 'cep_ranges' => $cepRanges];
}

function hz_resolve_zona_scope(string $zona): array {
    $distritos = [];
    $bairros = [];
    $cepRanges = [];
    foreach (hz_sp_distritos_oficiais() as $d) {
        if ($d['zona'] === $zona) {
            $distritos[$d['distrito']] = true;
            $bairros[$d['distrito']] = true;
        }
    }
    foreach (hz_sp_bairro_aliases() as $alias => $officialDist) {
        if (isset($distritos[$officialDist])) {
            $bairros[$alias] = true;
        }
    }
    foreach (hz_sp_faixas_cep() as $f) {
        $matchesZone = ($f['zona_cep'] === $zona);
        if (!$matchesZone) {
            foreach ($f['distritos'] as $fd) {
                if (isset($distritos[$fd])) {
                    $matchesZone = true;
                    break;
                }
            }
        }
        if ($matchesZone) {
            $cepRanges[] = [$f['inicio_num'], $f['fim_num']];
            foreach ($f['bairros'] as $fb) {
                $bairros[$fb] = true;
            }
        }
    }
    return [
        'distritos' => array_keys($distritos),
        'bairros' => array_keys($bairros),
        'cep_ranges' => $cepRanges,
    ];
}

function hz_resolve_territorial_filters(array $input, string $alias = 'i'): array {
    $p = $alias !== '' ? ($alias . '.') : '';
    $estado = strtoupper(trim((string) ($input['estado'] ?? '')));
    if ($estado === 'TODOS') $estado = '';
    $cidade = trim((string) ($input['cidade'] ?? ''));
    if (hz_loc_norm($cidade) === 'todas' || hz_loc_norm($cidade) === 'todos') $cidade = '';
    $zona = hz_normalize_zona((string) ($input['zona'] ?? '')) ?? '';
    $distrito = trim((string) ($input['distrito'] ?? ''));
    if (hz_loc_norm($distrito) === 'todos') $distrito = '';
    $bairro = trim((string) ($input['bairro'] ?? ''));
    if (hz_loc_norm($bairro) === 'todos') $bairro = '';
    $rua = trim((string) ($input['rua'] ?? ''));
    $cepRaw = trim((string) ($input['cep'] ?? ''));
    if ($cepRaw === '' && (!empty($input['cep_inicio']) || !empty($input['cep_fim']))) {
        $cepRaw = trim((string) ($input['cep_inicio'] ?? '')) . ' a ' . trim((string) ($input['cep_fim'] ?? ''));
    }
    $q = trim((string) ($input['q'] ?? ''));

    $cepRes = $cepRaw !== '' ? hz_parse_cep_query($cepRaw) : null;
    if (!$cepRes && $q !== '') {
        $qCep = hz_parse_cep_query($q);
        if ($qCep !== null) {
            $cepRes = $qCep;
            $q = '';
        }
    }

    $where = [];
    $params = [];
    $summary = [];

    if ($estado !== '') {
        $where[] = "{$p}estado = ?";
        $params[] = substr($estado, 0, 2);
        $summary[] = "Estado: {$estado}";
    }
    if ($cidade !== '') {
        $where[] = "{$p}cidade = ?";
        $params[] = $cidade;
        $summary[] = "Cidade: {$cidade}";
    }
    if ($zona !== '') {
        $scope = hz_resolve_zona_scope($zona);
        $orParts = [];
        if (!empty($scope['bairros'])) {
            $ph = implode(',', array_fill(0, count($scope['bairros']), '?'));
            $orParts[] = "LOWER({$p}bairro) IN ({$ph})";
            foreach ($scope['bairros'] as $bn) {
                $params[] = mb_strtolower($bn, 'UTF-8');
            }
        }
        foreach ($scope['cep_ranges'] as [$rMin, $rMax]) {
            $orParts[] = "CAST(REPLACE(COALESCE({$p}cep, ''), '-', '') AS UNSIGNED) BETWEEN ? AND ?";
            $params[] = $rMin;
            $params[] = $rMax;
        }
        if (!empty($orParts)) {
            $where[] = '(' . implode(' OR ', $orParts) . ')';
        }
        $summary[] = $zona;
    }
    if ($distrito !== '') {
        $dScope = hz_resolve_distrito_scope($distrito);
        $orParts = [];
        if (!empty($dScope['bairros'])) {
            $ph = implode(',', array_fill(0, count($dScope['bairros']), '?'));
            $orParts[] = "LOWER({$p}bairro) IN ({$ph})";
            foreach ($dScope['bairros'] as $bn) {
                $params[] = mb_strtolower($bn, 'UTF-8');
            }
        }
        if (!empty($orParts)) {
            $where[] = '(' . implode(' OR ', $orParts) . ')';
        }
        $summary[] = "Distrito: {$distrito}";
    }
    if ($bairro !== '') {
        $where[] = "{$p}bairro = ?";
        $params[] = $bairro;
        $summary[] = "Bairro: {$bairro}";
    }
    if ($rua !== '') {
        // Ignora buscas por número de rua ou apartamento por privacidade
        $ruaClean = hz_clean_street($rua);
        $ruaTerm = $ruaClean !== '' ? $ruaClean : $rua;
        if (preg_match('/^\d+$/', trim($rua))) {
            $where[] = '1 = 0';
        } else {
            $where[] = "COALESCE({$p}logradouro, '') LIKE ?";
            $params[] = '%' . $ruaTerm . '%';
        }
        $summary[] = "Rua: {$ruaTerm}";
    }
    if ($cepRes !== null) {
        $where[] = "CAST(REPLACE(COALESCE({$p}cep, ''), '-', '') AS UNSIGNED) BETWEEN ? AND ?";
        $params[] = $cepRes['min_num'];
        $params[] = $cepRes['max_num'];
        $summary[] = $cepRes['label'];
    }
    if ($q !== '') {
        $qZona = hz_normalize_zona($q);
        if ($qZona !== null && $zona === '') {
            $qScope = hz_resolve_zona_scope($qZona);
            $orParts = [];
            if (!empty($qScope['bairros'])) {
                $ph = implode(',', array_fill(0, count($qScope['bairros']), '?'));
                $orParts[] = "LOWER({$p}bairro) IN ({$ph})";
                foreach ($qScope['bairros'] as $bn) $params[] = mb_strtolower($bn, 'UTF-8');
            }
            if (!empty($orParts)) $where[] = '(' . implode(' OR ', $orParts) . ')';
            $summary[] = $qZona;
        } else {
            $like = '%' . $q . '%';
            $where[] = "({$p}titulo LIKE ? OR {$p}bairro LIKE ? OR {$p}cidade LIKE ? OR {$p}estado LIKE ? OR COALESCE({$p}logradouro, '') LIKE ? OR COALESCE({$p}resumo_llm, '') LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like, $like);
            $summary[] = "Busca: {$q}";
        }
    }

    return [
        'where' => $where,
        'params' => $params,
        'filters' => [
            'estado' => $estado,
            'cidade' => $cidade,
            'zona' => $zona,
            'distrito' => $distrito,
            'bairro' => $bairro,
            'rua' => $rua,
            'cep' => $cepRaw,
            'q' => $q,
        ],
        'cep_resolution' => $cepRes,
        'summary' => $summary,
        'has_active' => !empty($where),
    ];
}

function hz_get_cascading_location_options(PDO $db, callable $cacheRemember, array $filters): array {
    $estado = strtoupper(trim((string) ($filters['estado'] ?? '')));
    if ($estado === 'TODOS') $estado = '';
    $cidade = trim((string) ($filters['cidade'] ?? ''));
    if (hz_loc_norm($cidade) === 'todas' || hz_loc_norm($cidade) === 'todos') $cidade = '';
    $zona = hz_normalize_zona((string) ($filters['zona'] ?? '')) ?? '';
    $distrito = trim((string) ($filters['distrito'] ?? ''));
    if (hz_loc_norm($distrito) === 'todos') $distrito = '';

    $isSpContext = ($estado === '' || $estado === 'SP')
        && ($cidade === '' || hz_loc_norm($cidade) === 'sao paulo');

    $cacheKey = 'hz:localidades:v2:' . md5(json_encode([$estado, $cidade, $zona, $distrito]));
    return $cacheRemember($cacheKey, 180, static function () use ($db, $estado, $cidade, $zona, $distrito, $isSpContext): array {
        $estados = $db->query("SELECT estado, COUNT(*) AS cnt FROM hz_imoveis WHERE ativo = 1 AND estado <> '' GROUP BY estado ORDER BY estado ASC")->fetchAll() ?: [];

        $cParams = [];
        $cSql = "SELECT cidade, estado, COUNT(*) AS cnt FROM hz_imoveis WHERE ativo = 1 AND cidade <> ''";
        if ($estado !== '') {
            $cSql .= ' AND estado = ?';
            $cParams[] = $estado;
        }
        $cSql .= ' GROUP BY cidade, estado ORDER BY cidade ASC LIMIT 120';
        $cst = $db->prepare($cSql);
        $cst->execute($cParams);
        $cidades = $cst->fetchAll() ?: [];

        $bWhere = ["ativo = 1", "bairro <> ''"];
        $bParams = [];
        if ($estado !== '') {
            $bWhere[] = 'estado = ?';
            $bParams[] = $estado;
        }
        if ($cidade !== '') {
            $bWhere[] = 'cidade = ?';
            $bParams[] = $cidade;
        }
        if ($isSpContext && $zona !== '') {
            $zScope = hz_resolve_zona_scope($zona);
            $zOr = [];
            if (!empty($zScope['bairros'])) {
                $ph = implode(',', array_fill(0, count($zScope['bairros']), '?'));
                $zOr[] = "LOWER(bairro) IN ({$ph})";
                foreach ($zScope['bairros'] as $bn) {
                    $bParams[] = mb_strtolower($bn, 'UTF-8');
                }
            }
            foreach ($zScope['cep_ranges'] as [$rMin, $rMax]) {
                $zOr[] = "CAST(REPLACE(COALESCE(cep, ''), '-', '') AS UNSIGNED) BETWEEN ? AND ?";
                $bParams[] = $rMin;
                $bParams[] = $rMax;
            }
            if (!empty($zOr)) {
                $bWhere[] = '(' . implode(' OR ', $zOr) . ')';
            }
        }
        if ($isSpContext && $distrito !== '') {
            $dScope = hz_resolve_distrito_scope($distrito);
            if (!empty($dScope['bairros'])) {
                $ph = implode(',', array_fill(0, count($dScope['bairros']), '?'));
                $bWhere[] = "LOWER(bairro) IN ({$ph})";
                foreach ($dScope['bairros'] as $bn) {
                    $bParams[] = mb_strtolower($bn, 'UTF-8');
                }
            }
        }
        $bSql = 'SELECT bairro, COUNT(*) AS cnt FROM hz_imoveis WHERE ' . implode(' AND ', $bWhere) . ' GROUP BY bairro ORDER BY bairro ASC LIMIT 200';
        $bst = $db->prepare($bSql);
        $bst->execute($bParams);
        $bairros = $bst->fetchAll() ?: [];

        $distritosAll = hz_sp_distritos_oficiais();
        $distritoZonaMap = [];
        foreach ($distritosAll as $dRow) {
            $distritoZonaMap[hz_loc_norm($dRow['distrito'])] = $dRow['zona'];
        }

        $distritosList = [];
        if ($isSpContext) {
            $distritosList = $zona !== ''
                ? array_values(array_filter($distritosAll, static fn($d) => $d['zona'] === $zona))
                : $distritosAll;
        }

        $faixasList = [];
        if ($isSpContext) {
            $distritoNorm = $distrito !== '' ? hz_loc_norm($distrito) : '';
            $faixasList = array_values(array_filter(hz_sp_faixas_cep(), static function (array $f) use ($zona, $distritoNorm, $distritoZonaMap): bool {
                if ($zona !== '') {
                    $matchesZona = ($f['zona_cep'] === $zona);
                    if (!$matchesZona) {
                        foreach ($f['distritos'] as $dn) {
                            if (($distritoZonaMap[hz_loc_norm($dn)] ?? '') === $zona) {
                                $matchesZona = true;
                                break;
                            }
                        }
                    }
                    if (!$matchesZona) return false;
                }
                if ($distritoNorm !== '') {
                    $hasD = false;
                    foreach ($f['distritos'] as $dn) {
                        if (hz_loc_norm($dn) === $distritoNorm) {
                            $hasD = true;
                            break;
                        }
                    }
                    if (!$hasD) return false;
                }
                return true;
            }));
        }

        return [
            'estados' => $estados,
            'cidades' => $cidades,
            'zonas' => $isSpContext ? ['Centro', 'Zona Sul', 'Zona Oeste', 'Zona Norte', 'Zona Leste'] : [],
            'distritos' => $distritosList,
            'bairros' => $bairros,
            'faixas_cep' => $faixasList,
            'is_sp_context' => $isSpContext,
            'total_distritos_sp' => count($distritosAll),
            'total_faixas_cep_sp' => count(hz_sp_faixas_cep()),
        ];
    });
}

function hz_handle_api_localidades(PDO $db, callable $cacheRemember): void {
    header('Content-Type: application/json; charset=utf-8');
    $cepRaw = trim((string) ($_GET['cep'] ?? ''));
    $cepRes = $cepRaw !== '' ? hz_parse_cep_query($cepRaw) : null;
    $data = hz_get_cascading_location_options($db, $cacheRemember, [
        'estado' => (string) ($_GET['estado'] ?? ''),
        'cidade' => (string) ($_GET['cidade'] ?? ''),
        'zona' => (string) ($_GET['zona'] ?? ''),
        'distrito' => (string) ($_GET['distrito'] ?? ''),
    ]);

    echo json_encode($data + ['cep_resolution' => $cepRes], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
