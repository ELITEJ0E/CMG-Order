// models/RegistrationModel.ts

export class RegistrationModel {
    fullName = '';
    gender: 'male' | 'female' | '' = '';
    birthMonth = '';
    birthDay = '';
    birthYear = '';
    email = '';
    confirmInfo = false;
    receiveOffers = false;
  
    constructor(init?: Partial<RegistrationModel>) {
      Object.assign(this, init);
    }
  }