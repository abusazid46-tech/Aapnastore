import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../state/auth_provider.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _addrCtrl = TextEditingController();
  bool _isRegister = false;
  bool _loading = false;
  String? _err;

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _err = null;
    });
    try {
      final auth = context.read<AuthProvider>();
      if (_isRegister) {
        await auth.register(_nameCtrl.text.trim(), _phoneCtrl.text.trim(), _passCtrl.text, _addrCtrl.text.trim());
      } else {
        await auth.login(_phoneCtrl.text.trim(), _passCtrl.text);
      }
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      setState(() => _err = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_isRegister ? 'Create Aapnastore Account' : 'Aapnastore Login')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            if (_err != null)
              Container(
                padding: const EdgeInsets.all(12),
                margin: const EdgeInsets.only(bottom: 14),
                decoration: BoxDecoration(color: Colors.red.shade50, borderRadius: BorderRadius.circular(8)),
                child: Text(_err!, style: TextStyle(color: Colors.red.shade800, fontWeight: FontWeight.w600)),
              ),
            if (_isRegister)
              TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'Full Name')),
            TextField(
              controller: _phoneCtrl,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: '10-digit Mobile Number'),
            ),
            TextField(
              controller: _passCtrl,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Password (min 6 chars)'),
            ),
            if (_isRegister)
              TextField(controller: _addrCtrl, decoration: const InputDecoration(labelText: 'Default Address')),
            const SizedBox(height: 20),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _loading ? null : _submit,
                child: Text(_loading ? 'Please wait...' : (_isRegister ? 'Register' : 'Log In')),
              ),
            ),
            TextButton(
              onPressed: () => setState(() => _isRegister = !_isRegister),
              child: Text(_isRegister ? 'Already have an account? Log In' : 'New to Aapnastore? Register'),
            ),
          ],
        ),
      ),
    );
  }
}
