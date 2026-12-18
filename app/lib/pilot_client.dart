import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';

http.Client pilotClient(String certificate) {
  final trust = SecurityContext(withTrustedRoots: false)
    ..setTrustedCertificatesBytes(base64Decode(certificate));
  return IOClient(
    HttpClient(context: trust)..connectionTimeout = const Duration(seconds: 8),
  );
}
