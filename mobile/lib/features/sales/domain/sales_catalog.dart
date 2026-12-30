class SaleProduct {
  const SaleProduct({
    required this.id,
    required this.name,
    required this.sku,
    required this.sellingPrice,
    required this.unit,
    this.barcode,
  });

  final int id;
  final String name;
  final String sku;
  final String sellingPrice;
  final String unit;
  final String? barcode;

  factory SaleProduct.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];

    if (id == null || name is! String) {
      throw const FormatException('Invalid product in sales catalogue.');
    }

    return SaleProduct(
      id: id,
      name: name,
      sku: json['sku']?.toString() ?? '',
      sellingPrice: json['selling_price']?.toString() ?? '0.00',
      unit: json['unit']?.toString() ?? 'unit',
      barcode: json['barcode']?.toString(),
    );
  }
}

class SaleLocation {
  const SaleLocation({
    required this.id,
    required this.name,
    required this.isDefault,
  });

  final int id;
  final String name;
  final bool isDefault;

  factory SaleLocation.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];

    if (id == null || name is! String) {
      throw const FormatException('Invalid stock location.');
    }

    return SaleLocation(
      id: id,
      name: name,
      isDefault: json['is_default'] == true,
    );
  }
}

class SaleCustomer {
  const SaleCustomer({
    required this.id,
    required this.name,
    this.phone,
    this.email,
  });

  final int id;
  final String name;
  final String? phone;
  final String? email;

  factory SaleCustomer.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];

    if (id == null || name is! String) {
      throw const FormatException('Invalid customer.');
    }

    return SaleCustomer(
      id: id,
      name: name,
      phone: json['phone'] as String?,
      email: json['email'] as String?,
    );
  }
}

class SalesCheckoutCatalog {
  const SalesCheckoutCatalog({
    required this.products,
    required this.locations,
    required this.customers,
  });

  final List<SaleProduct> products;
  final List<SaleLocation> locations;
  final List<SaleCustomer> customers;

  factory SalesCheckoutCatalog.fromResponses({
    required List<dynamic> products,
    required List<dynamic> locations,
    required List<dynamic> customers,
  }) {
    return SalesCheckoutCatalog(
      products: products
          .map((item) => SaleProduct.fromJson(_asMap(item)))
          .toList(growable: false),
      locations: locations
          .map((item) => SaleLocation.fromJson(_asMap(item)))
          .toList(growable: false),
      customers: customers
          .map((item) => SaleCustomer.fromJson(_asMap(item)))
          .toList(growable: false),
    );
  }
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) return value;

  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }

  throw const FormatException('Invalid catalogue response item.');
}

int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}
