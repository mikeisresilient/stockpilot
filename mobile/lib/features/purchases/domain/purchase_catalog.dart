class PurchaseSupplier {
  const PurchaseSupplier({required this.id, required this.name});
  final int id;
  final String name;

  factory PurchaseSupplier.fromJson(Map<String, dynamic> json) {
    final id = _catalogInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid supplier in purchase catalogue.');
    }
    return PurchaseSupplier(id: id, name: name);
  }
}

class PurchaseProduct {
  const PurchaseProduct({
    required this.id,
    required this.name,
    required this.sku,
    required this.unit,
    required this.costPrice,
  });

  final int id;
  final String name;
  final String sku;
  final String unit;
  final String costPrice;

  factory PurchaseProduct.fromJson(Map<String, dynamic> json) {
    final id = _catalogInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid product in purchase catalogue.');
    }
    return PurchaseProduct(
      id: id,
      name: name,
      sku: json['sku']?.toString() ?? '',
      unit: json['unit']?.toString() ?? 'unit',
      costPrice: json['cost_price']?.toString() ?? '0.00',
    );
  }
}

class PurchaseLocation {
  const PurchaseLocation({
    required this.id,
    required this.name,
    required this.isDefault,
  });

  final int id;
  final String name;
  final bool isDefault;

  factory PurchaseLocation.fromJson(Map<String, dynamic> json) {
    final id = _catalogInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid stock location.');
    }
    return PurchaseLocation(
      id: id,
      name: name,
      isDefault: json['is_default'] == true,
    );
  }
}

class PurchaseCatalog {
  const PurchaseCatalog({
    required this.suppliers,
    required this.products,
    required this.locations,
  });

  final List<PurchaseSupplier> suppliers;
  final List<PurchaseProduct> products;
  final List<PurchaseLocation> locations;

  factory PurchaseCatalog.fromResponses({
    required List<dynamic> suppliers,
    required List<dynamic> products,
    required List<dynamic> locations,
  }) {
    return PurchaseCatalog(
      suppliers: suppliers
          .map((e) => PurchaseSupplier.fromJson(_catalogMap(e)))
          .toList(growable: false),
      products: products
          .map((e) => PurchaseProduct.fromJson(_catalogMap(e)))
          .toList(growable: false),
      locations: locations
          .map((e) => PurchaseLocation.fromJson(_catalogMap(e)))
          .toList(growable: false),
    );
  }
}

Map<String, dynamic> _catalogMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, item) => MapEntry(key.toString(), item));
  }
  throw const FormatException('Invalid purchase catalogue response.');
}

int? _catalogInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}
