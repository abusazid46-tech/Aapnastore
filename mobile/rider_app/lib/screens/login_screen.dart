import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../state/rider_provider.dart';

class RiderLoginScreen extends StatefulWidget {
  const RiderLoginScreen({super.key});
  @override
  State<RiderLoginScreen> createState() => _RiderLoginScreenState();
}

class _RiderLoginScreenState extends State<RiderLoginScreen> {
  final _userCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _storeCtrl = TextEditingController();
  String _fleetType = 'store';
  bool _loading = false;
  String? _err;

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _err = null;
    });
    try {
      await context.read<RiderProvider>().login(
            _userCtrl.text.trim(),
            _passCtrl.text,
            storeSlug: _fleetType == 'store' ? _storeCtrl.text.trim() : '',
            fleetType: _fleetType,
          );
    } catch (e) {
      setState(() => _err = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Aapnastore Rider Login')),
      body: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            if (_err != null) Text(_err!, style: const TextStyle(color: Colors.red)),
            DropdownButtonFormField<String>(
              value: _fleetType,
              decoration: const InputDecoration(labelText: 'Fleet Type'),
              items: const [
                DropdownMenuItem(value: 'store', child: Text('Store Rider')),
                DropdownMenuItem(value: 'platform', child: Text('Aapnastore Platform Fleet')),
              ],
              onChanged: (v) => setState(() => _fleetType = v ?? 'store'),
            ),
            if (_fleetType == 'store')
              TextField(controller: _storeCtrl, decoration: const InputDecoration(labelText: 'Store Slug (optional)')),
            TextField(controller: _userCtrl, decoration: const InputDecoration(labelText: 'Username / Phone')),
            TextField(controller: _passCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Password')),
            const SizedBox(height: 20),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _loading ? null : _submit,
                child: Text(_loading ? 'Logging in...' : 'Log In'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
